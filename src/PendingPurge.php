<?php

declare(strict_types=1);

namespace Mgknetcom\CloudflareCache;

use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Container\Container;
use Mgknetcom\CloudflareCache\Jobs\PurgeCloudflareCache;

/**
 * Queued purges. Input is validated now, the request is sent by the job.
 * Each method returns true when a job was queued, false when it was not needed
 * (disabled, empty list, or the same purge is already waiting in the queue).
 */
class PendingPurge
{
    public function __construct(
        protected CloudflareCache $cache,
        protected Container $container,
    ) {}

    /**
     * Debounced: the job waits purge_everything_debounce_seconds and every other call in that time is dropped.
     */
    public function purgeEverything(): bool
    {
        return $this->dispatch(PurgeType::Everything, []);
    }

    /**
     * @param  iterable<mixed>|string  $urls
     */
    public function purgeUrls(iterable|string $urls): bool
    {
        return $this->dispatch(PurgeType::Urls, $urls);
    }

    /**
     * @param  iterable<mixed>|string  $tags
     */
    public function purgeTags(iterable|string $tags): bool
    {
        return $this->dispatch(PurgeType::Tags, $tags);
    }

    /**
     * @param  iterable<mixed>|string  $hosts
     */
    public function purgeHosts(iterable|string $hosts): bool
    {
        return $this->dispatch(PurgeType::Hosts, $hosts);
    }

    /**
     * @param  iterable<mixed>|string  $prefixes
     */
    public function purgePrefixes(iterable|string $prefixes): bool
    {
        return $this->dispatch(PurgeType::Prefixes, $prefixes);
    }

    /**
     * @param  iterable<mixed>|string  $items
     */
    public function dispatch(PurgeType $type, iterable|string $items): bool
    {
        $items = $this->cache->normalize($type, $items);

        if (($type !== PurgeType::Everything && $items === []) || ! $this->cache->enabled()) {
            return false;
        }

        $job = new PurgeCloudflareCache($type, $items);

        if ($type === PurgeType::Everything && $job->debounceSeconds > 0) {
            $job->delay($job->debounceSeconds);
        }

        if (! (new UniqueLock($this->container->make(Cache::class)))->acquire($job)) {
            return false;
        }

        $this->container->make(Dispatcher::class)->dispatch($job);

        return true;
    }
}
