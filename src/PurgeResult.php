<?php

declare(strict_types=1);

namespace Mgknetcom\CloudflareCache;

/**
 * The outcome of one purge call (which may have sent several requests).
 *
 * "ok" is true when Cloudflare accepted every request. "skipped" is true when nothing was sent:
 * the package is disabled or not configured, or the list was empty after normalisation.
 */
final readonly class PurgeResult
{
    /**
     * @param  list<string>  $items  the normalised URLs, tags, hosts or prefixes
     * @param  list<string>  $ids  purge request IDs returned by Cloudflare
     * @param  list<array{code: int, message: string}>  $errors  messages Cloudflare sent with a successful answer
     */
    public function __construct(
        public PurgeType $type,
        public array $items,
        public bool $ok,
        public bool $skipped,
        public array $ids = [],
        public array $errors = [],
        public int $requests = 0,
    ) {}

    /**
     * @param  list<string>  $items
     */
    public static function skipped(PurgeType $type, array $items): self
    {
        return new self($type, $items, ok: false, skipped: true);
    }
}
