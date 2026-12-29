<?php

declare(strict_types=1);

namespace Mgknetcom\CloudflareCache\Exceptions;

use InvalidArgumentException;

/**
 * A URL, tag, host or prefix that Cloudflare would refuse. Thrown before any request is sent.
 */
class InvalidPurgeTarget extends InvalidArgumentException
{
    public static function make(string $kind, string $value, string $reason): self
    {
        return new self("Invalid {$kind} \"{$value}\": {$reason}.");
    }
}
