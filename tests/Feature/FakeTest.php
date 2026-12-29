<?php

use Mgknetcom\CloudflareCache\CloudflareCache as Service;
use Mgknetcom\CloudflareCache\Exceptions\InvalidPurgeTarget;
use Mgknetcom\CloudflareCache\Facades\CloudflareCache;
use Mgknetcom\CloudflareCache\Jobs\PurgeCloudflareCache;
use Mgknetcom\CloudflareCache\PurgeType;
use Mgknetcom\CloudflareCache\Testing\CloudflareCacheFake;
use PHPUnit\Framework\AssertionFailedError;

it('records purges without sending requests', function () {
    // Http::preventStrayRequests() is on, so a real request would fail the test.
    $fake = CloudflareCache::fake();

    CloudflareCache::purgeEverything();
    CloudflareCache::purgeUrls(['/ads', '/ad/1']);
    CloudflareCache::purgeTags('Cat-1');
    CloudflareCache::purgeHosts('static.example.com');
    CloudflareCache::purgePrefixes('www.example.com/blog');

    CloudflareCache::assertPurgedEverything();
    CloudflareCache::assertPurgedUrls(['https://www.example.com/ads', '/ad/1']);
    CloudflareCache::assertPurgedTags(['cat-1']);
    CloudflareCache::assertPurgedHosts(['static.example.com']);
    CloudflareCache::assertPurgedPrefixes(['www.example.com/blog']);

    expect($fake)->toBeInstanceOf(CloudflareCacheFake::class)
        ->and(app(Service::class))->toBe($fake)
        ->and($fake->purges())->toHaveCount(5);
});

it('works when the package is not configured', function () {
    config(['cloudflare-cache.zone_id' => null]);
    CloudflareCache::fake();

    CloudflareCache::purgeTags('a');

    CloudflareCache::assertPurgedTags('a');
});

it('records queued purges as queued', function () {
    $fake = CloudflareCache::fake();

    expect(CloudflareCache::queue()->purgeTags(['a']))->toBeTrue()
        ->and(CloudflareCache::queue()->purgeEverything())->toBeTrue();

    CloudflareCache::assertPurgedTags(['a']);
    CloudflareCache::assertPurgedEverything();
    expect(array_column($fake->purges(), 'queued'))->toBe([true, true]);
});

it('is used by the job too', function () {
    $fake = CloudflareCache::fake();

    app()->call([new PurgeCloudflareCache(PurgeType::Urls, ['https://www.example.com/a']), 'handle']);

    $fake->assertPurgedUrls('https://www.example.com/a');
});

it('asserts nothing was purged', function () {
    CloudflareCache::fake();

    CloudflareCache::purgeUrls([]);

    CloudflareCache::assertNothingPurged();
});

it('fails the assertions when the purge did not happen', function (Closure $assertion) {
    CloudflareCache::fake();
    CloudflareCache::purgeUrls('/a');

    expect($assertion)->toThrow(AssertionFailedError::class);
})->with([
    'everything' => fn () => CloudflareCache::assertPurgedEverything(),
    'other url' => fn () => CloudflareCache::assertPurgedUrls(['/a', '/b']),
    'tags' => fn () => CloudflareCache::assertPurgedTags('a'),
    'nothing' => fn () => CloudflareCache::assertNothingPurged(),
]);

it('still validates input', function () {
    CloudflareCache::fake();

    CloudflareCache::purgeTags('a,b');
})->throws(InvalidPurgeTarget::class);
