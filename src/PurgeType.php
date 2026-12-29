<?php

declare(strict_types=1);

namespace Mgknetcom\CloudflareCache;

/**
 * What a purge request removes. The value is the key in the Cloudflare request body.
 */
enum PurgeType: string
{
    case Everything = 'purge_everything';
    case Urls = 'files';
    case Tags = 'tags';
    case Hosts = 'hosts';
    case Prefixes = 'prefixes';

    public function label(): string
    {
        return match ($this) {
            self::Everything => 'everything',
            self::Urls => 'URLs',
            self::Tags => 'tags',
            self::Hosts => 'hosts',
            self::Prefixes => 'prefixes',
        };
    }
}
