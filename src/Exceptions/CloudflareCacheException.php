<?php

declare(strict_types=1);

namespace Mgknetcom\CloudflareCache\Exceptions;

use RuntimeException;

/**
 * Cloudflare refused a request or could not be reached. The message carries Cloudflare's error
 * codes and messages; the API token is always scrubbed from it.
 */
class CloudflareCacheException extends RuntimeException
{
    /**
     * @param  list<array{code: int, message: string}>  $errors
     */
    final public function __construct(
        string $message,
        public readonly int $status = 0,
        public readonly array $errors = [],
    ) {
        parent::__construct($message, $status);
    }

    /**
     * @param  list<array{code: int, message: string}>  $errors
     */
    public static function fromResponse(int $status, array $errors, ?string $secret = null): static
    {
        $details = $errors === []
            ? 'no error details in the answer'
            : implode('; ', array_map(fn (array $error): string => "[{$error['code']}] {$error['message']}", $errors));

        $errors = array_map(fn (array $error): array => [
            'code' => $error['code'],
            'message' => self::redact($error['message'], $secret),
        ], $errors);

        return new static(self::redact("Cloudflare API request failed (HTTP {$status}): {$details}", $secret), $status, $errors);
    }

    public static function unreachable(string $reason, ?string $secret = null): static
    {
        return new static(self::redact("Cloudflare API could not be reached: {$reason}", $secret));
    }

    public static function notConfigured(): static
    {
        return new static('Cloudflare cache is not configured: set CLOUDFLARE_CACHE_ZONE_ID and CLOUDFLARE_CACHE_API_TOKEN.');
    }

    /**
     * @return list<int>
     */
    public function errorCodes(): array
    {
        return array_column($this->errors, 'code');
    }

    public static function redact(string $text, ?string $secret): string
    {
        if ($secret === null || $secret === '') {
            return $text;
        }

        return str_replace($secret, '[redacted]', $text);
    }
}
