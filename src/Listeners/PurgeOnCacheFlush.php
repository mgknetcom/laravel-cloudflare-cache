<?php

declare(strict_types=1);

namespace Mgknetcom\CloudflareCache\Listeners;

use Illuminate\Contracts\Config\Repository as Config;
use Mgknetcom\CloudflareCache\CloudflareCache;

/**
 * Queues a debounced "purge everything" when purge_on_cache_flush is on and a cache store is cleared:
 * the CacheFlushed event (Cache::clear()) or the "cache:cleared" event of "php artisan cache:clear".
 */
class PurgeOnCacheFlush
{
    public function __construct(
        protected CloudflareCache $cache,
        protected Config $config,
    ) {}

    public function handle(mixed ...$payload): void
    {
        if ((bool) $this->config->get('cloudflare-cache.purge_on_cache_flush', false)) {
            $this->cache->queue()->purgeEverything();
        }
    }
}
