<?php

use Mgknetcom\CloudflareCache\Exceptions\InvalidPurgeTarget;
use Mgknetcom\CloudflareCache\Support\Normalizer;

it('lowers the scheme and the host of a URL but keeps the path as it is', function () {
    expect(Normalizer::urls(['HTTPS://WWW.Example.COM/Ads/Phones', 'https://www.example.com/Ads/Phones']))
        ->toBe(['https://www.example.com/Ads/Phones']);
});

it('drops the fragment of a URL, because it never reaches the cache', function () {
    expect(Normalizer::urls(['https://example.com/blog#top', 'https://example.com/blog']))
        ->toBe(['https://example.com/blog']);
});

it('keeps the query string and the port of a URL', function () {
    expect(Normalizer::urls(['https://example.com:8443/ads?page=2']))
        ->toBe(['https://example.com:8443/ads?page=2']);
});

it('turns an international domain and path into the ASCII form a browser sends', function () {
    expect(Normalizer::urls(['https://магазин.bg/обяви', 'https://xn--80aairftm.bg/%D0%BE%D0%B1%D1%8F%D0%B2%D0%B8']))
        ->toBe(['https://xn--80aairftm.bg/%D0%BE%D0%B1%D1%8F%D0%B2%D0%B8'])
        ->and(Normalizer::hosts(['Магазин.bg']))->toBe(['xn--80aairftm.bg'])
        ->and(Normalizer::prefixes(['магазин.bg/blog']))->toBe(['xn--80aairftm.bg/blog']);
});

it('joins a path to a base URL with a path of its own', function () {
    expect(Normalizer::urls(['/ads'], 'https://example.com/shop/'))->toBe(['https://example.com/shop/ads']);
});

it('refuses a protocol relative URL', function () {
    Normalizer::urls(['//example.com/ads'], 'https://example.com');
})->throws(InvalidPurgeTarget::class);

it('accepts a tag of exactly the maximum length and refuses one character more', function () {
    $tag = str_repeat('a', Normalizer::MAX_TAG_LENGTH);

    expect(Normalizer::tags([$tag]))->toBe([$tag]);
    expect(fn () => Normalizer::tags([$tag.'a']))->toThrow(InvalidPurgeTarget::class);
});

it('refuses a tag with a comma or a non ASCII character', function (string $tag) {
    Normalizer::tags([$tag]);
})->throws(InvalidPurgeTarget::class)->with(['cat,1', 'категория', "tab\there"]);

it('flattens nested lists and Stringable values', function () {
    $stringable = new class implements Stringable
    {
        public function __toString(): string
        {
            return 'b';
        }
    };

    expect(Normalizer::tags(['a', ['b', [$stringable, 'c']]]))->toBe(['a', 'b', 'c']);
});

it('refuses a host that is too long or has an empty label', function (string $host) {
    Normalizer::hosts([$host]);
})->throws(InvalidPurgeTarget::class)->with([str_repeat('a', 64).'.com', 'www..example.com', '-bad.example.com']);
