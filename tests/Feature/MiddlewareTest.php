<?php

use Illuminate\Support\Facades\Route;
use Mgknetcom\CloudflareCache\Facades\CloudflareCache;

beforeEach(function () {
    $public = ['Cache-Control' => 'public, max-age=60'];

    Route::middleware('cloudflare.tags:home')->group(function () use ($public) {
        Route::get('/public', function () use ($public) {
            CloudflareCache::tag('cat-45', ['user-7', 'CAT-45']);

            return response('ok', 200, $public);
        });
        Route::get('/private', function () {
            CloudflareCache::tag('cat-45');

            return response('ok');
        });
        Route::get('/no-store', fn () => response('ok', 200, ['Cache-Control' => 'no-store']));
        Route::post('/public', fn () => response('ok', 200, $public));
        Route::get('/missing', fn () => response('no', 404, $public));
        Route::get('/existing', fn () => response('ok', 200, $public + ['Cache-Tag' => 'old,home']));
        Route::get('/many', function () use ($public) {
            CloudflareCache::tag(array_map(fn (int $i): string => sprintf('tag-%015d', $i), range(1, 2000)));

            return response('ok', 200, $public);
        });
    });

    Route::get('/untagged', fn () => response('ok', 200, $public))->middleware('cloudflare.tags');
});

it('writes collected and parameter tags into the header', function () {
    $this->get('/public')->assertHeader('Cache-Tag', 'cat-45,user-7,home');
});

it('skips responses a shared cache may not store', function (string $uri) {
    $this->get($uri)->assertHeaderMissing('Cache-Tag');
})->with(['/private', '/no-store']);

it('can tag private responses when a Cache Rule overrides the origin headers', function () {
    config(['cloudflare-cache.tag_only_cacheable' => false]);

    $this->get('/private')->assertHeader('Cache-Tag', 'cat-45,home');
});

it('skips non GET requests and unsuccessful responses', function () {
    $this->post('/public')->assertHeaderMissing('Cache-Tag');
    $this->get('/missing')->assertHeaderMissing('Cache-Tag');
});

it('merges with a tag header already on the response', function () {
    $this->get('/existing')->assertHeader('Cache-Tag', 'old,home');
});

it('writes no header without tags', function () {
    $this->get('/untagged')->assertHeaderMissing('Cache-Tag');
});

it('uses the configured header name', function () {
    config(['cloudflare-cache.tag_header' => 'Edge-Cache-Tag']);

    $this->get('/public')->assertHeader('Edge-Cache-Tag', 'cat-45,user-7,home')->assertHeaderMissing('Cache-Tag');
});

it('keeps the header within the Cloudflare size limit', function () {
    $header = $this->get('/many')->headers->get('Cache-Tag');

    expect(strlen($header))->toBeLessThanOrEqual(16 * 1024)
        ->and($header)->toStartWith('tag-000000000000001,')
        ->and($header)->not->toContain(',,');
});

it('starts every request with no tags', function () {
    $this->get('/public');

    expect(CloudflareCache::tags())->toBe([]);
    $this->get('/untagged')->assertHeaderMissing('Cache-Tag');
});

it('collects tags outside a request too', function () {
    CloudflareCache::tag('a', 'b')->tag('A');

    expect(CloudflareCache::tags())->toBe(['a', 'b']);
});
