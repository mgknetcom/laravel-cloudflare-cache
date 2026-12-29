<?php

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Mgknetcom\CloudflareCache\Jobs\PurgeCloudflareCache;
use Mgknetcom\CloudflareCache\PurgeType;
use Mgknetcom\CloudflareCache\Tests\TestCase;

const VERIFY_URL = 'https://api.cloudflare.com/client/v4/user/tokens/verify';
const ZONE_URL = 'https://api.cloudflare.com/client/v4/zones/'.TestCase::ZONE;

it('purges everything now with --all --sync', function () {
    Http::fake([PURGE_URL => cloudflareOk('id-1')]);

    $this->artisan('cloudflare-cache:purge', ['--all' => true, '--sync' => true])
        ->expectsOutputToContain('Purged everything in 1 request(s) (id id-1).')
        ->assertSuccessful();

    expect(sentBodies())->toBe([['purge_everything' => true]]);
});

it('purges several kinds at once with --sync', function () {
    Http::fake([PURGE_URL => cloudflareOk()]);

    $this->artisan('cloudflare-cache:purge', [
        '--url' => ['/ads', '/ads'],
        '--tag' => ['cat-1'],
        '--host' => ['static.example.com'],
        '--prefix' => ['www.example.com/blog'],
        '--sync' => true,
    ])->expectsOutputToContain('Purged 1 URLs')->assertSuccessful();

    expect(sentBodies())->toBe([
        ['files' => ['https://www.example.com/ads']],
        ['tags' => ['cat-1']],
        ['hosts' => ['static.example.com']],
        ['prefixes' => ['www.example.com/blog']],
    ]);
});

it('queues by default', function () {
    Queue::fake();

    $this->artisan('cloudflare-cache:purge', ['--tag' => ['cat-1']])
        ->expectsOutputToContain('Queued purge of 1 tags.')
        ->assertSuccessful();
    $this->artisan('cloudflare-cache:purge', ['--tag' => ['cat-1']])
        ->expectsOutputToContain('already waiting')
        ->assertSuccessful();

    Queue::assertPushed(PurgeCloudflareCache::class, fn (PurgeCloudflareCache $job): bool => $job->type === PurgeType::Tags);
    Queue::assertPushed(PurgeCloudflareCache::class, 1);
});

it('needs something to purge', function () {
    $this->artisan('cloudflare-cache:purge')->expectsOutputToContain('Give --all')->assertFailed();
});

it('does not combine --all with a list', function () {
    $this->artisan('cloudflare-cache:purge', ['--all' => true, '--url' => ['/a']])->assertFailed();
});

it('warns and sends nothing when not configured', function () {
    config(['cloudflare-cache.zone_id' => null]);
    Http::fake();

    $this->artisan('cloudflare-cache:purge', ['--all' => true, '--sync' => true])
        ->expectsOutputToContain('Nothing was sent')
        ->assertSuccessful();

    Http::assertNothingSent();
});

it('fails with the Cloudflare message and without the token', function () {
    Http::fake([PURGE_URL => cloudflareError([['code' => 1012, 'message' => 'bad '.TestCase::TOKEN]])]);

    $this->artisan('cloudflare-cache:purge', ['--all' => true, '--sync' => true])
        ->expectsOutputToContain('[1012] bad [redacted]')
        ->doesntExpectOutputToContain(TestCase::TOKEN)
        ->assertFailed();
});

it('fails on bad input', function () {
    $this->artisan('cloudflare-cache:purge', ['--url' => ['nope'], '--sync' => true])
        ->expectsOutputToContain('Invalid URL')
        ->assertFailed();
});

it('verifies the token and the zone', function () {
    Http::fake([
        VERIFY_URL => Http::response(['success' => true, 'errors' => [], 'result' => ['id' => 't1', 'status' => 'active']]),
        ZONE_URL => Http::response(['success' => true, 'errors' => [], 'result' => ['name' => 'example.com', 'status' => 'active', 'plan' => ['name' => 'Free Website']]]),
    ]);

    $this->artisan('cloudflare-cache:verify')
        ->expectsOutputToContain('Token: active')
        ->expectsOutputToContain('Zone: example.com (active, plan Free Website)')
        ->doesntExpectOutputToContain(TestCase::TOKEN)
        ->assertSuccessful();

    Http::assertSent(fn ($request): bool => $request->method() === 'GET'
        && $request->url() === VERIFY_URL
        && $request->hasHeader('Authorization', 'Bearer '.TestCase::TOKEN));
});

it('fails the verify when the token is rejected', function () {
    Http::fake([
        VERIFY_URL => cloudflareError([['code' => 1000, 'message' => 'Invalid API Token']], 401),
        ZONE_URL => cloudflareError([['code' => 9109, 'message' => 'Unauthorized to access requested resource']], 403),
    ]);

    $this->artisan('cloudflare-cache:verify')
        ->expectsOutputToContain('[1000] Invalid API Token')
        ->expectsOutputToContain('[9109]')
        ->assertFailed();
});

it('fails the verify for a token that is not active', function () {
    Http::fake([
        VERIFY_URL => Http::response(['success' => true, 'errors' => [], 'result' => ['status' => 'disabled']]),
        ZONE_URL => Http::response(['success' => true, 'errors' => [], 'result' => ['name' => 'example.com', 'status' => 'active']]),
    ]);

    $this->artisan('cloudflare-cache:verify')->expectsOutputToContain('Token: disabled')->assertFailed();
});

it('fails the verify when not configured', function () {
    config(['cloudflare-cache.api_token' => null]);
    Http::fake();

    $this->artisan('cloudflare-cache:verify')->expectsOutputToContain('Not configured')->assertFailed();
    Http::assertNothingSent();
});
