<?php

declare(strict_types=1);

namespace Mgknetcom\CloudflareCache\Support;

use Mgknetcom\CloudflareCache\Exceptions\InvalidPurgeTarget;
use Mgknetcom\CloudflareCache\PurgeType;

/**
 * Cleans purge input: trims, drops empty values, checks the format Cloudflare expects and removes
 * duplicates while keeping the first order.
 */
final class Normalizer
{
    /** Cloudflare limit for one cache tag. */
    public const MAX_TAG_LENGTH = 1024;

    /**
     * @param  iterable<mixed>  $items
     * @return list<string>
     */
    public static function normalize(PurgeType $type, iterable $items, ?string $baseUrl = null): array
    {
        return match ($type) {
            PurgeType::Everything => [],
            PurgeType::Urls => self::urls($items, $baseUrl),
            PurgeType::Tags => self::tags($items),
            PurgeType::Hosts => self::hosts($items),
            PurgeType::Prefixes => self::prefixes($items),
        };
    }

    /**
     * Full http(s) URLs. A path that starts with "/" is joined to $baseUrl (the app URL).
     *
     * @param  iterable<mixed>  $items
     * @return list<string>
     */
    public static function urls(iterable $items, ?string $baseUrl = null): array
    {
        $out = [];

        foreach (self::strings($items) as $url) {
            if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
                if ($baseUrl === null || $baseUrl === '') {
                    throw InvalidPurgeTarget::make('URL', $url, 'a relative path needs app.url to be set');
                }

                $url = rtrim($baseUrl, '/').$url;
            }

            // parse_url() breaks some bytes of a raw UTF-8 path, so the host goes to ASCII and the rest is encoded first.
            if (preg_match('#^([a-z][a-z0-9+.-]*://)([^/?\#]*)(.*)$#is', $url, $m) === 1) {
                $url = $m[1].self::asciiHost($m[2]).self::encodeNonAscii($m[3]);
            }

            $parts = parse_url($url);
            $scheme = is_array($parts) ? strtolower($parts['scheme'] ?? '') : '';

            if (! is_array($parts) || ! in_array($scheme, ['http', 'https'], true) || ($parts['host'] ?? '') === '') {
                throw InvalidPurgeTarget::make('URL', $url, 'expected a full http or https URL');
            }

            $url = self::canonicalUrl($parts, $scheme, $url);
            $out[$url] = $url;
        }

        return array_values($out);
    }

    /**
     * The form of the URL the cache sees: lower case scheme and host (international names in ASCII),
     * non ASCII characters of the path and query percent encoded, no fragment and no user info.
     *
     * @param  array<string, int|string>  $parts
     */
    private static function canonicalUrl(array $parts, string $scheme, string $original): string
    {
        $host = self::asciiHost((string) $parts['host']);

        if (! self::validHost($host)) {
            throw InvalidPurgeTarget::make('URL', $original, 'expected a full http or https URL');
        }

        $url = $scheme.'://'.$host.(isset($parts['port']) ? ':'.$parts['port'] : '');
        $url .= self::encodeNonAscii((string) ($parts['path'] ?? ''));

        if (isset($parts['query']) && $parts['query'] !== '') {
            $url .= '?'.self::encodeNonAscii((string) $parts['query']);
        }

        return $url;
    }

    private static function encodeNonAscii(string $value): string
    {
        return (string) preg_replace_callback('/[^\x21-\x7E]/', fn (array $m): string => rawurlencode($m[0]), $value);
    }

    /** Lower case host name; an international name becomes its ASCII (punycode) form when ext-intl is there. */
    private static function asciiHost(string $host): string
    {
        $host = mb_strtolower($host);

        if (preg_match('/[^\x00-\x7F]/', $host) === 1 && function_exists('idn_to_ascii')) {
            $ascii = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            $host = is_string($ascii) ? $ascii : $host;
        }

        return $host;
    }

    /**
     * Cloudflare compares tags without case, so "Cat-1" and "cat-1" count as one.
     *
     * @param  iterable<mixed>  $items
     * @return list<string>
     */
    public static function tags(iterable $items): array
    {
        $out = [];

        foreach (self::strings($items) as $tag) {
            if (str_contains($tag, ',')) {
                throw InvalidPurgeTarget::make('tag', $tag, 'a tag cannot contain a comma');
            }

            if (preg_match('/[^\x21-\x7E ]/', $tag) === 1) {
                throw InvalidPurgeTarget::make('tag', $tag, 'use printable ASCII characters only');
            }

            if (strlen($tag) > self::MAX_TAG_LENGTH) {
                throw InvalidPurgeTarget::make('tag', substr($tag, 0, 40).'...', 'longer than '.self::MAX_TAG_LENGTH.' characters');
            }

            $out[strtolower($tag)] ??= $tag;
        }

        return array_values($out);
    }

    /**
     * Host names in lower case. A URL is accepted and reduced to its host.
     *
     * @param  iterable<mixed>  $items
     * @return list<string>
     */
    public static function hosts(iterable $items): array
    {
        $out = [];

        foreach (self::strings($items) as $value) {
            $host = self::asciiHost(explode('/', self::withoutScheme($value), 2)[0]);

            if (! self::validHost($host)) {
                throw InvalidPurgeTarget::make('host', $value, 'expected a host name such as www.example.com');
            }

            $out[$host] = $host;
        }

        return array_values($out);
    }

    /**
     * "host/path" without a scheme, query or fragment, the form Cloudflare expects.
     *
     * @param  iterable<mixed>  $items
     * @return list<string>
     */
    public static function prefixes(iterable $items): array
    {
        $out = [];

        foreach (self::strings($items) as $value) {
            $prefix = self::withoutScheme($value);

            if (str_contains($prefix, '?') || str_contains($prefix, '#')) {
                throw InvalidPurgeTarget::make('prefix', $value, 'a prefix cannot have a query string or fragment');
            }

            $parts = explode('/', $prefix, 2);
            $host = self::asciiHost($parts[0]);
            $path = $parts[1] ?? null;

            if (! self::validHost($host)) {
                throw InvalidPurgeTarget::make('prefix', $value, 'expected host/path such as www.example.com/blog');
            }

            $prefix = $path === null ? $host : $host.'/'.$path;
            $out[$prefix] = $prefix;
        }

        return array_values($out);
    }

    /**
     * @param  iterable<mixed>  $items
     * @return list<string>
     */
    private static function strings(iterable $items): array
    {
        $out = [];

        foreach ($items as $item) {
            if (is_iterable($item)) {
                array_push($out, ...self::strings($item));

                continue;
            }

            if (! is_string($item) && ! is_int($item) && ! $item instanceof \Stringable) {
                throw new InvalidPurgeTarget('Purge values must be strings, got '.get_debug_type($item).'.');
            }

            $item = trim((string) $item);

            if ($item !== '') {
                $out[] = $item;
            }
        }

        return $out;
    }

    private static function withoutScheme(string $value): string
    {
        return (string) preg_replace('#^[a-z][a-z0-9+.-]*://#i', '', $value);
    }

    private static function validHost(string $host): bool
    {
        return preg_match('/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)(\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*$/', $host) === 1;
    }
}
