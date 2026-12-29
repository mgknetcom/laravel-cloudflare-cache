<?php

use Mgknetcom\CloudflareCache\Exceptions\InvalidPurgeTarget;
use Mgknetcom\CloudflareCache\PurgeType;
use Mgknetcom\CloudflareCache\Support\Normalizer;

it('trims, drops empty values and removes duplicate URLs', function () {
    expect(Normalizer::urls([' https://example.com/a ', '', 'https://example.com/a', ['https://example.com/b'], null ?? '']))
        ->toBe(['https://example.com/a', 'https://example.com/b']);
});

it('joins a path to the base URL', function () {
    expect(Normalizer::urls(['/ads', '/ads?page=2'], 'https://www.example.com/'))
        ->toBe(['https://www.example.com/ads', 'https://www.example.com/ads?page=2']);
});

it('refuses URLs that are not full http or https URLs', function (string $url) {
    Normalizer::urls([$url]);
})->with(['ftp://example.com/a', 'example.com/a', 'https://', '//example.com/a'])->throws(InvalidPurgeTarget::class);

it('refuses a relative path without a base URL', function () {
    Normalizer::urls(['/ads']);
})->throws(InvalidPurgeTarget::class, 'app.url');

it('de-duplicates tags without case and keeps the first spelling', function () {
    expect(Normalizer::tags(['Cat-45', 'cat-45', ' user-7 ', 'CAT-45']))->toBe(['Cat-45', 'user-7']);
});

it('refuses bad tags', function (string $tag) {
    Normalizer::tags([$tag]);
})->with([
    'comma' => 'a,b',
    'non ascii' => 'категория',
    'control character' => "a\tb",
    'too long' => str_repeat('a', 1025),
])->throws(InvalidPurgeTarget::class);

it('reduces hosts to lower case host names', function () {
    expect(Normalizer::hosts(['https://WWW.Example.com/path', 'www.example.com', 'static.example.com']))
        ->toBe(['www.example.com', 'static.example.com']);
});

it('refuses bad hosts', function () {
    Normalizer::hosts(['not a host']);
})->throws(InvalidPurgeTarget::class);

it('removes the scheme from prefixes and lowers only the host', function () {
    expect(Normalizer::prefixes(['https://WWW.example.com/Blog', 'www.example.com/Blog', 'example.com']))
        ->toBe(['www.example.com/Blog', 'example.com']);
});

it('refuses prefixes with a query string', function () {
    Normalizer::prefixes(['www.example.com/a?b=1']);
})->throws(InvalidPurgeTarget::class);

it('refuses values that are not strings', function () {
    Normalizer::tags([new stdClass]);
})->throws(InvalidPurgeTarget::class, 'stdClass');

it('returns nothing for purge everything', function () {
    expect(Normalizer::normalize(PurgeType::Everything, ['x']))->toBe([]);
});
