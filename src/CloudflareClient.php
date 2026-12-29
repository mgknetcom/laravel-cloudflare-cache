<?php

declare(strict_types=1);

namespace Mgknetcom\CloudflareCache;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Mgknetcom\CloudflareCache\Exceptions\CloudflareCacheException;
use Throwable;

/**
 * Thin client for the few Cloudflare API endpoints the package needs. The token is read from the
 * config on every call and never kept on the object, so it does not end up in dumps or serialised jobs.
 */
class CloudflareClient
{
    public function __construct(
        protected Config $config,
        protected Http $http,
    ) {}

    public function zoneId(): string
    {
        return $this->string('zone_id');
    }

    public function configured(): bool
    {
        return $this->zoneId() !== '' && $this->string('api_token') !== '';
    }

    /**
     * POST /zones/{zone}/purge_cache with one request body.
     *
     * @param  array<string, mixed>  $body
     * @return array{result: array<string, mixed>, errors: list<array{code: int, message: string}>}
     */
    public function purge(array $body): array
    {
        return $this->send('post', 'zones/'.rawurlencode($this->zoneId()).'/purge_cache', $body);
    }

    /**
     * GET /user/tokens/verify: is the token valid and active?
     *
     * @return array<string, mixed>
     */
    public function verifyToken(): array
    {
        return $this->send('get', 'user/tokens/verify')['result'];
    }

    /**
     * GET /zones/{zone}: can the token read the zone?
     *
     * @return array<string, mixed>
     */
    public function zone(): array
    {
        return $this->send('get', 'zones/'.rawurlencode($this->zoneId()))['result'];
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array{result: array<string, mixed>, errors: list<array{code: int, message: string}>}
     */
    protected function send(string $method, string $path, array $body = []): array
    {
        if (! $this->configured()) {
            throw CloudflareCacheException::notConfigured();
        }

        $token = $this->string('api_token');

        $request = $this->http
            ->baseUrl(rtrim($this->string('base_url', 'https://api.cloudflare.com/client/v4'), '/'))
            ->withToken($token)
            ->acceptJson()
            ->timeout(max(1, $this->int('timeout', 10)))
            ->retry(
                max(1, $this->int('retries', 2) + 1),
                max(0, $this->int('retry_sleep_ms', 500)),
                fn (Throwable $e): bool => $e instanceof ConnectionException
                    || ($e instanceof RequestException && ($e->response->serverError() || $e->response->status() === 429)),
                throw: false,
            );

        try {
            /** @var Response $response */
            $response = $method === 'get' ? $request->get($path) : $request->post($path, $body);
        } catch (ConnectionException $e) {
            // The original exception is not chained: its trace arguments may hold the request and its headers.
            throw CloudflareCacheException::unreachable($e->getMessage(), $token);
        }

        $json = $response->json();
        $json = is_array($json) ? $json : [];
        $errors = $this->errors($json['errors'] ?? []);

        if ($response->failed() || ($json['success'] ?? false) !== true) {
            throw CloudflareCacheException::fromResponse($response->status(), $errors, $token);
        }

        $result = $json['result'] ?? [];

        /** @var array<string, mixed> $result */
        $result = is_array($result) ? $result : [];

        return ['result' => $result, 'errors' => $errors];
    }

    /**
     * @return list<array{code: int, message: string}>
     */
    protected function errors(mixed $errors): array
    {
        if (! is_array($errors)) {
            return [];
        }

        $out = [];

        foreach ($errors as $error) {
            if (is_array($error)) {
                $code = $error['code'] ?? 0;
                $message = $error['message'] ?? '';
                $out[] = [
                    'code' => is_numeric($code) ? (int) $code : 0,
                    'message' => is_scalar($message) ? (string) $message : '',
                ];
            }
        }

        return $out;
    }

    protected function string(string $key, string $default = ''): string
    {
        $value = $this->config->get('cloudflare-cache.'.$key);

        $value = is_scalar($value) ? trim((string) $value) : '';

        return $value === '' ? $default : $value;
    }

    protected function int(string $key, int $default): int
    {
        $value = $this->config->get('cloudflare-cache.'.$key);

        return is_numeric($value) ? (int) $value : $default;
    }
}
