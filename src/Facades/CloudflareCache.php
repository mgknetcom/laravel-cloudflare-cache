<?php

declare(strict_types=1);

namespace Mgknetcom\CloudflareCache\Facades;

use Illuminate\Support\Facades\Facade;
use Mgknetcom\CloudflareCache\CloudflareCache as Service;
use Mgknetcom\CloudflareCache\Testing\CloudflareCacheFake;

/**
 * @method static bool enabled()
 * @method static \Mgknetcom\CloudflareCache\PurgeResult purgeEverything()
 * @method static \Mgknetcom\CloudflareCache\PurgeResult purgeUrls(iterable<mixed>|string $urls)
 * @method static \Mgknetcom\CloudflareCache\PurgeResult purgeTags(iterable<mixed>|string $tags)
 * @method static \Mgknetcom\CloudflareCache\PurgeResult purgeHosts(iterable<mixed>|string $hosts)
 * @method static \Mgknetcom\CloudflareCache\PurgeResult purgePrefixes(iterable<mixed>|string $prefixes)
 * @method static \Mgknetcom\CloudflareCache\PurgeResult purge(\Mgknetcom\CloudflareCache\PurgeType $type, iterable<mixed>|string $items = [])
 * @method static \Mgknetcom\CloudflareCache\PendingPurge queue()
 * @method static Service tag(iterable<mixed>|string ...$tags)
 * @method static list<string> tags()
 * @method static \Mgknetcom\CloudflareCache\CloudflareClient client()
 * @method static void assertPurgedEverything()
 * @method static void assertPurgedUrls(iterable<mixed>|string $urls)
 * @method static void assertPurgedTags(iterable<mixed>|string $tags)
 * @method static void assertPurgedHosts(iterable<mixed>|string $hosts)
 * @method static void assertPurgedPrefixes(iterable<mixed>|string $prefixes)
 * @method static void assertNothingPurged()
 *
 * @see Service
 * @see CloudflareCacheFake
 */
class CloudflareCache extends Facade
{
    public static function fake(): CloudflareCacheFake
    {
        $fake = static::getFacadeApplication()?->make(CloudflareCacheFake::class);

        if (! $fake instanceof CloudflareCacheFake) {
            throw new \RuntimeException('The application is not available to create the fake.');
        }

        static::swap($fake);

        return $fake;
    }

    protected static function getFacadeAccessor(): string
    {
        return Service::class;
    }
}
