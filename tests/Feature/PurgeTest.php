<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Mgknetcom\CloudflareCache\CloudflareCache as Service;
use Mgknetcom\CloudflareCache\Exceptions\CloudflareCacheException;
use Mgknetcom\CloudflareCache\Exceptions\InvalidPurgeTarget;
use Mgknetcom\CloudflareCache\Facades\CloudflareCache;
use Mgknetcom\CloudflareCache\PurgeType;
use Mgknetcom\CloudflareCache\Tests\TestCase;

it('purges everything with one POST, the bearer token and a JSON body', function () {
    Http::fake([PURGE_URL => cloudflareOk('abc')]);

    $result = CloudflareCache::purgeEverything();

    expect($result->ok)->toBeTrue()
        ->and($result->skipped)->toBeFalse()
        ->and($result->ids)->toBe(['abc'])
        ->and($result->requests)->toBe(1)
        ->and($result->type)->toBe(PurgeType::Everything);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request->url() === PURGE_URL
        && $request->hasHeader('Authorization', 'Bearer '.TestCase::TOKEN)
        && $request->isJson()
        && $request->data() === ['purge_everything' => true]);
    Http::assertSentCount(1);
});

it('purges URLs, joining paths to app.url and removing duplicates', function () {
    Http::fake([PURGE_URL => cloudflareOk()]);

    $result = CloudflareCache::purgeUrls(['/ads', 'https://www.example.com/ads', 'https://cdn.example.com/a.css']);

    expect($result->items)->toBe(['https://www.example.com/ads', 'https://cdn.example.com/a.css']);
    expect(sentBodies())->toBe([['files' => ['https://www.example.com/ads', 'https://cdn.example.com/a.css']]]);
});

it('accepts a single string', function () {
    Http::fake([PURGE_URL => cloudflareOk()]);

    CloudflareCache::purgeTags('cat-45');

    expect(sentBodies())->toBe([['tags' => ['cat-45']]]);
});

it('splits long lists into requests of batch_size', function () {
    Http::fake([PURGE_URL => cloudflareOk('x')]);

    $urls = array_map(fn (int $i): string => "https://www.example.com/ad/{$i}", range(1, 65));
    $result = CloudflareCache::purgeUrls($urls);

    expect($result->requests)->toBe(3)
        ->and(array_map(fn (array $body): int => count($body['files']), sentBodies()))->toBe([30, 30, 5])
        ->and(array_merge(...array_column(sentBodies(), 'files')))->toBe($urls);
});

it('respects a custom batch size', function () {
    config(['cloudflare-cache.batch_size' => 2]);
    Http::fake([PURGE_URL => cloudflareOk()]);

    CloudflareCache::purgeHosts(['a.example.com', 'b.example.com', 'c.example.com']);

    expect(sentBodies())->toBe([['hosts' => ['a.example.com', 'b.example.com']], ['hosts' => ['c.example.com']]]);
});

it('sends hosts, prefixes and tags under their own keys', function () {
    Http::fake([PURGE_URL => cloudflareOk()]);

    CloudflareCache::purgeHosts(['https://Static.Example.com/x']);
    CloudflareCache::purgePrefixes(['https://www.example.com/blog']);
    CloudflareCache::purgeTags(['Cat-45', 'cat-45', 'user-7']);

    expect(sentBodies())->toBe([
        ['hosts' => ['static.example.com']],
        ['prefixes' => ['www.example.com/blog']],
        ['tags' => ['Cat-45', 'user-7']],
    ]);
});

it('sends nothing and returns a skipped result when disabled', function (array $config) {
    config($config);
    Http::fake();

    $result = CloudflareCache::purgeEverything();

    expect($result->skipped)->toBeTrue()->and($result->ok)->toBeFalse()->and(CloudflareCache::enabled())->toBeFalse();
    Http::assertNothingSent();
})->with([
    'switched off' => [['cloudflare-cache.enabled' => false]],
    'no zone' => [['cloudflare-cache.zone_id' => null]],
    'no token' => [['cloudflare-cache.api_token' => '']],
]);

it('sends nothing for an empty list', function () {
    Http::fake();

    expect(CloudflareCache::purgeUrls(['', ' '])->skipped)->toBeTrue();
    Http::assertNothingSent();
});

it('validates input before sending, even when disabled', function () {
    config(['cloudflare-cache.enabled' => false]);
    Http::fake();

    CloudflareCache::purgeUrls(['not a url']);
})->throws(InvalidPurgeTarget::class);

it('maps Cloudflare errors to a typed exception without the token', function () {
    Http::fake([PURGE_URL => cloudflareError([
        ['code' => 1012, 'message' => 'Request must contain one of "purge_everything", "files", "tags", "hosts" or "prefixes"'],
        ['code' => 9109, 'message' => 'Invalid access token '.TestCase::TOKEN],
    ], 403)]);

    try {
        CloudflareCache::purgeTags(['a']);
        $this->fail('No exception');
    } catch (CloudflareCacheException $e) {
        expect($e->status)->toBe(403)
            ->and($e->errorCodes())->toBe([1012, 9109])
            ->and($e->getMessage())->toContain('HTTP 403', '[1012]', '[9109]')
            ->and($e->getMessage())->not->toContain(TestCase::TOKEN)
            ->and(json_encode($e->errors))->not->toContain(TestCase::TOKEN)
            ->and($e->getPrevious())->toBeNull();
    }
});

it('treats success false on HTTP 200 as an error', function () {
    Http::fake([PURGE_URL => cloudflareError([['code' => 1134, 'message' => 'Purge rate limited']], 200)]);

    CloudflareCache::purgeEverything();
})->throws(CloudflareCacheException::class, '[1134] Purge rate limited');

it('treats an answer that is not JSON as an error', function () {
    Http::fake([PURGE_URL => Http::response('<html>bad gateway</html>', 200)]);

    CloudflareCache::purgeEverything();
})->throws(CloudflareCacheException::class, 'no error details');

it('retries 5xx and 429 answers', function () {
    Http::fake([PURGE_URL => Http::sequence()
        ->push(['success' => false, 'errors' => []], 502)
        ->push(['success' => false, 'errors' => [['code' => 10000, 'message' => 'rate limited']]], 429)
        ->push(['success' => true, 'errors' => [], 'result' => ['id' => 'ok']])]);

    expect(CloudflareCache::purgeEverything()->ids)->toBe(['ok']);
    Http::assertSentCount(3);
});

it('does not retry a 4xx answer', function () {
    Http::fake([PURGE_URL => cloudflareError([['code' => 1012, 'message' => 'bad']], 400)]);

    expect(fn () => CloudflareCache::purgeEverything())->toThrow(CloudflareCacheException::class);
    Http::assertSentCount(1);
});

it('gives up after the configured retries', function () {
    config(['cloudflare-cache.retries' => 1]);
    Http::fake([PURGE_URL => Http::response(['success' => false, 'errors' => []], 503)]);

    expect(fn () => CloudflareCache::purgeEverything())->toThrow(CloudflareCacheException::class, 'HTTP 503');
    Http::assertSentCount(2);
});

it('maps connection errors without the token and without chaining the original', function () {
    Http::fake([PURGE_URL => fn () => throw new ConnectionException('cURL error 28: timed out, token '.TestCase::TOKEN)]);

    try {
        CloudflareCache::purgeEverything();
        $this->fail('No exception');
    } catch (CloudflareCacheException $e) {
        expect($e->getMessage())->toContain('could not be reached', 'timed out')
            ->not->toContain(TestCase::TOKEN)
            ->and($e->getPrevious())->toBeNull();
    }
});

it('uses a custom base URL', function () {
    config(['cloudflare-cache.base_url' => 'https://cf.test/v4/']);
    Http::fake(['https://cf.test/v4/zones/*' => cloudflareOk()]);

    expect(CloudflareCache::purgeEverything()->ok)->toBeTrue();
});

it('keeps messages Cloudflare sends with a successful answer', function () {
    Http::fake([PURGE_URL => Http::response(['success' => true, 'errors' => [['code' => 1, 'message' => 'note']], 'result' => ['id' => 'x']])]);

    expect(CloudflareCache::purgeEverything()->errors)->toBe([['code' => 1, 'message' => 'note']]);
});

it('is bound as a singleton under its class and an alias', function () {
    expect(app('cloudflare-cache'))->toBe(app(Service::class));
});
