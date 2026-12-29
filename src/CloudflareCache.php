<?php

declare(strict_types=1);

namespace Mgknetcom\CloudflareCache;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use Mgknetcom\CloudflareCache\Support\Normalizer;

/**
 * Purges the Cloudflare cache of one zone and collects cache tags for responses.
 */
class CloudflareCache
{
    public function __construct(
        protected Container $container,
        protected Config $config,
        protected CloudflareClient $client,
    ) {}

    /**
     * True when the switch is on and both the zone ID and the API token are set.
     */
    public function enabled(): bool
    {
        return (bool) $this->config->get('cloudflare-cache.enabled', true) && $this->client->configured();
    }

    public function purgeEverything(): PurgeResult
    {
        return $this->purge(PurgeType::Everything);
    }

    /**
     * Full URLs, or paths starting with "/" that are joined to app.url.
     *
     * @param  iterable<mixed>|string  $urls
     */
    public function purgeUrls(iterable|string $urls): PurgeResult
    {
        return $this->purge(PurgeType::Urls, $urls);
    }

    /**
     * @param  iterable<mixed>|string  $tags
     */
    public function purgeTags(iterable|string $tags): PurgeResult
    {
        return $this->purge(PurgeType::Tags, $tags);
    }

    /**
     * @param  iterable<mixed>|string  $hosts
     */
    public function purgeHosts(iterable|string $hosts): PurgeResult
    {
        return $this->purge(PurgeType::Hosts, $hosts);
    }

    /**
     * @param  iterable<mixed>|string  $prefixes  "host/path" (a scheme is removed)
     */
    public function purgePrefixes(iterable|string $prefixes): PurgeResult
    {
        return $this->purge(PurgeType::Prefixes, $prefixes);
    }

    /**
     * Validates and sends at once. Bad input throws InvalidPurgeTarget even when the package is disabled.
     *
     * @param  iterable<mixed>|string  $items
     */
    public function purge(PurgeType $type, iterable|string $items = []): PurgeResult
    {
        $items = $this->normalize($type, $items);

        if (($type !== PurgeType::Everything && $items === []) || ! $this->enabled()) {
            return PurgeResult::skipped($type, $items);
        }

        return $this->send($type, $items);
    }

    /**
     * The same purge methods, sent from a queued job.
     */
    public function queue(): PendingPurge
    {
        return new PendingPurge($this, $this->container);
    }

    /**
     * Adds cache tags to the current response (written by the "cloudflare.tags" middleware).
     *
     * @param  iterable<mixed>|string  ...$tags
     */
    public function tag(iterable|string ...$tags): static
    {
        $this->collector()->add($tags);

        return $this;
    }

    /**
     * @return list<string>
     */
    public function tags(): array
    {
        return $this->collector()->all();
    }

    public function client(): CloudflareClient
    {
        return $this->client;
    }

    /**
     * @param  iterable<mixed>|string  $items
     * @return list<string>
     */
    public function normalize(PurgeType $type, iterable|string $items): array
    {
        $appUrl = $this->config->get('app.url');

        return Normalizer::normalize($type, is_string($items) ? [$items] : $items, is_string($appUrl) ? $appUrl : null);
    }

    /**
     * @return int<1, max>
     */
    public function batchSize(): int
    {
        $size = $this->config->get('cloudflare-cache.batch_size', 30);

        return max(1, is_numeric($size) ? (int) $size : 30);
    }

    public function debounceSeconds(): int
    {
        $seconds = $this->config->get('cloudflare-cache.purge_everything_debounce_seconds', 60);

        return max(0, is_numeric($seconds) ? (int) $seconds : 60);
    }

    /**
     * @param  list<string>  $items  already normalised
     */
    protected function send(PurgeType $type, array $items): PurgeResult
    {
        $bodies = $type === PurgeType::Everything
            ? [['purge_everything' => true]]
            : array_map(fn (array $chunk): array => [$type->value => $chunk], array_chunk($items, $this->batchSize()));

        $ids = [];
        $errors = [];

        foreach ($bodies as $body) {
            $answer = $this->client->purge($body);
            $id = $answer['result']['id'] ?? null;

            if (is_string($id) && $id !== '') {
                $ids[] = $id;
            }

            array_push($errors, ...$answer['errors']);
        }

        return new PurgeResult($type, $items, ok: true, skipped: false, ids: $ids, errors: $errors, requests: count($bodies));
    }

    protected function collector(): TagCollector
    {
        return $this->container->make(TagCollector::class);
    }
}
