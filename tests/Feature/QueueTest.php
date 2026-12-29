<?php

use Illuminate\Bus\UniqueLock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Mgknetcom\CloudflareCache\Exceptions\CloudflareCacheException;
use Mgknetcom\CloudflareCache\Facades\CloudflareCache;
use Mgknetcom\CloudflareCache\Jobs\PurgeCloudflareCache;
use Mgknetcom\CloudflareCache\PurgeType;
use Mgknetcom\CloudflareCache\Tests\TestCase;

it('queues a job with the normalised list', function () {
    Queue::fake();

    expect(CloudflareCache::queue()->purgeUrls(['/ads', '/ads', '/ad/1']))->toBeTrue();

    Queue::assertPushed(PurgeCloudflareCache::class, fn (PurgeCloudflareCache $job): bool => $job->type === PurgeType::Urls
        && $job->items === ['https://www.example.com/ads', 'https://www.example.com/ad/1']);
});

it('queues tags, hosts and prefixes', function () {
    Queue::fake();

    CloudflareCache::queue()->purgeTags(['cat-1']);
    CloudflareCache::queue()->purgeHosts(['www.example.com']);
    CloudflareCache::queue()->purgePrefixes(['www.example.com/blog']);

    Queue::assertPushed(PurgeCloudflareCache::class, 3);
});

it('keeps the token out of the queued payload', function () {
    $job = new PurgeCloudflareCache(PurgeType::Tags, ['cat-1']);

    expect(serialize($job))->not->toContain(TestCase::TOKEN)->not->toContain(TestCase::ZONE);
});

it('sends the request when the job runs', function () {
    Http::fake([PURGE_URL => cloudflareOk()]);

    CloudflareCache::queue()->purgeTags(['cat-1', 'user-7']);

    expect(sentBodies())->toBe([['tags' => ['cat-1', 'user-7']]]);
});

it('queues nothing when disabled or empty', function () {
    Queue::fake();

    expect(CloudflareCache::queue()->purgeUrls([]))->toBeFalse();

    config(['cloudflare-cache.api_token' => null]);
    expect(CloudflareCache::queue()->purgeEverything())->toBeFalse();

    Queue::assertNothingPushed();
});

it('debounces purge everything: one delayed job for many calls', function () {
    Queue::fake();

    foreach (range(1, 10) as $i) {
        CloudflareCache::queue()->purgeEverything();
    }

    Queue::assertPushed(PurgeCloudflareCache::class, 1);
    Queue::assertPushed(PurgeCloudflareCache::class, fn (PurgeCloudflareCache $job): bool => $job->delay === 60
        && $job->uniqueFor() === 360);
});

it('queues purge everything again once the waiting job has started', function () {
    Queue::fake();

    CloudflareCache::queue()->purgeEverything();
    (new UniqueLock(Cache::store()))->release(new PurgeCloudflareCache(PurgeType::Everything));

    expect(CloudflareCache::queue()->purgeEverything())->toBeTrue();
    Queue::assertPushed(PurgeCloudflareCache::class, 2);
});

it('sends purge everything at once when the debounce is 0', function () {
    config(['cloudflare-cache.purge_everything_debounce_seconds' => 0]);
    Queue::fake();

    CloudflareCache::queue()->purgeEverything();

    Queue::assertPushed(PurgeCloudflareCache::class, fn (PurgeCloudflareCache $job): bool => $job->delay === null);
});

it('does not queue the same list twice while it waits, but does queue a different list', function () {
    Queue::fake();

    expect(CloudflareCache::queue()->purgeUrls(['/a']))->toBeTrue()
        ->and(CloudflareCache::queue()->purgeUrls(['/a']))->toBeFalse()
        ->and(CloudflareCache::queue()->purgeUrls(['/b']))->toBeTrue()
        ->and(CloudflareCache::queue()->purgeTags(['/a']))->toBeTrue();

    Queue::assertPushed(PurgeCloudflareCache::class, 3);
});

it('releases the lock when the job runs on the sync queue', function () {
    Http::fake([PURGE_URL => cloudflareOk()]);

    expect(CloudflareCache::queue()->purgeUrls(['/a']))->toBeTrue()
        ->and(CloudflareCache::queue()->purgeUrls(['/a']))->toBeTrue();

    Http::assertSentCount(2);
});

it('uses the configured connection, queue, tries and backoff', function () {
    config([
        'cloudflare-cache.queue.connection' => 'redis',
        'cloudflare-cache.queue.name' => 'cdn',
        'cloudflare-cache.queue.tries' => 3,
        'cloudflare-cache.queue.backoff' => [1, 2],
    ]);

    $job = new PurgeCloudflareCache(PurgeType::Urls, ['https://www.example.com/a']);

    expect($job->connection)->toBe('redis')
        ->and($job->queue)->toBe('cdn')
        ->and($job->tries)->toBe(3)
        ->and($job->backoff())->toBe([1, 2]);
});

it('lets the job fail so the queue retries it', function () {
    Http::fake([PURGE_URL => cloudflareError([['code' => 1012, 'message' => 'bad']])]);

    (new PurgeCloudflareCache(PurgeType::Tags, ['a']))->handle(app(Mgknetcom\CloudflareCache\CloudflareCache::class));
})->throws(CloudflareCacheException::class);

it('logs the final failure without the token', function () {
    Log::spy();

    $job = new PurgeCloudflareCache(PurgeType::Tags, ['a', 'b']);
    $job->failed(new RuntimeException('boom with '.TestCase::TOKEN));
    $job->failed(CloudflareCacheException::fromResponse(403, [['code' => 9109, 'message' => 'Unauthorized']]));

    Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context): bool => $message === 'Cloudflare cache purge failed'
        && $context['type'] === 'tags'
        && $context['count'] === 2
        && str_contains((string) $context['error'], 'boom with [redacted]')
        && ! str_contains(json_encode($context), TestCase::TOKEN))->once();
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context): bool => $context['codes'] === [9109])->once();
});
