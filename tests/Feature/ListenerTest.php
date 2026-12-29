<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Mgknetcom\CloudflareCache\Jobs\PurgeCloudflareCache;
use Mgknetcom\CloudflareCache\PurgeType;

it('does nothing on a cache flush by default', function () {
    Queue::fake();

    Cache::clear();
    $this->artisan('cache:clear')->assertSuccessful();

    Queue::assertNothingPushed();
});

it('queues one debounced purge everything on cache clears when turned on', function () {
    config(['cloudflare-cache.purge_on_cache_flush' => true]);
    Queue::fake();

    Cache::put('x', 1);
    Cache::clear();
    Cache::store('array')->clear();

    Queue::assertPushed(PurgeCloudflareCache::class, fn (PurgeCloudflareCache $job): bool => $job->type === PurgeType::Everything);
    Queue::assertPushed(PurgeCloudflareCache::class, 1);
});

it('runs on php artisan cache:clear', function () {
    config(['cloudflare-cache.purge_on_cache_flush' => true]);
    Queue::fake();

    $this->artisan('cache:clear')->assertSuccessful();

    Queue::assertPushed(PurgeCloudflareCache::class, 1);
});
