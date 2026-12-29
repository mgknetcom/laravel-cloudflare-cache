<?php

use Illuminate\Support\Facades\Http;
use Mgknetcom\CloudflareCache\Exceptions\CloudflareCacheException;
use Mgknetcom\CloudflareCache\Facades\CloudflareCache;
use Mgknetcom\CloudflareCache\Jobs\PurgeCloudflareCache;
use Mgknetcom\CloudflareCache\PurgeType;

it('stops at the first failed batch and reports it, after the earlier batches were sent', function () {
    config(['cloudflare-cache.batch_size' => 2, 'cloudflare-cache.retries' => 0]);
    Http::fakeSequence(PURGE_URL)
        ->push(['success' => true, 'errors' => [], 'messages' => [], 'result' => ['id' => 'one']])
        ->push(['success' => false, 'errors' => [['code' => 1015, 'message' => 'rate limited']], 'messages' => [], 'result' => null], 400);

    expect(fn () => CloudflareCache::purgeUrls(['/a', '/b', '/c', '/d', '/e']))
        ->toThrow(CloudflareCacheException::class, 'rate limited');

    expect(sentBodies())->toHaveCount(2);
});

it('sends every batch again when the queued job is retried, so a purge is never half done', function () {
    config(['cloudflare-cache.batch_size' => 2, 'cloudflare-cache.retries' => 0]);
    Http::fakeSequence(PURGE_URL)
        ->push(['success' => true, 'errors' => [], 'messages' => [], 'result' => ['id' => 'one']])
        ->push(['success' => false, 'errors' => [['code' => 10000, 'message' => 'temporary']], 'messages' => [], 'result' => null], 400)
        ->push(['success' => true, 'errors' => [], 'messages' => [], 'result' => ['id' => 'two']])
        ->push(['success' => true, 'errors' => [], 'messages' => [], 'result' => ['id' => 'three']]);

    $job = new PurgeCloudflareCache(PurgeType::Urls, ['https://www.example.com/a', 'https://www.example.com/b', 'https://www.example.com/c']);

    expect(fn () => app()->call([$job, 'handle']))->toThrow(CloudflareCacheException::class);
    app()->call([$job, 'handle']);

    expect(array_column(sentBodies(), 'files'))->toBe([
        ['https://www.example.com/a', 'https://www.example.com/b'],
        ['https://www.example.com/c'],
        ['https://www.example.com/a', 'https://www.example.com/b'],
        ['https://www.example.com/c'],
    ]);
});

it('sends nothing when turned off even with a zone and a token', function () {
    config(['cloudflare-cache.enabled' => false]);
    Http::fake();

    $result = CloudflareCache::purgeEverything();

    expect($result->skipped)->toBeTrue();
    Http::assertNothingSent();
});
