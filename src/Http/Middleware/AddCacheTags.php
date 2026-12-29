<?php

declare(strict_types=1);

namespace Mgknetcom\CloudflareCache\Http\Middleware;

use Closure;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Request;
use Mgknetcom\CloudflareCache\Support\Normalizer;
use Mgknetcom\CloudflareCache\TagCollector;
use Symfony\Component\HttpFoundation\Response;

/**
 * Writes the collected cache tags (and tags given as middleware parameters, "cloudflare.tags:home,ads")
 * into the tag header of successful GET and HEAD responses.
 */
class AddCacheTags
{
    /** Cloudflare reads up to 16 KB of the Cache-Tag header. */
    public const MAX_HEADER_BYTES = 16 * 1024;

    public function __construct(
        protected TagCollector $collector,
        protected Config $config,
    ) {}

    public function handle(Request $request, Closure $next, string ...$tags): mixed
    {
        $response = $next($request);
        $collected = $this->collector->all();

        // The tags belong to this response only (long running workers and tests reuse the container).
        $this->collector->flush();

        if (! $response instanceof Response || ! $request->isMethodCacheable() || ! $response->isSuccessful()) {
            return $response;
        }

        if ((bool) $this->config->get('cloudflare-cache.tag_only_cacheable', true) && ! $this->sharedCacheable($response)) {
            return $response;
        }

        $headerName = $this->config->get('cloudflare-cache.tag_header', 'Cache-Tag');
        $headerName = is_string($headerName) && $headerName !== '' ? $headerName : 'Cache-Tag';

        $existing = array_map('trim', explode(',', (string) $response->headers->get($headerName, '')));
        $all = Normalizer::tags([$existing, $collected, $tags]);

        if ($all === []) {
            return $response;
        }

        $response->headers->set($headerName, $this->fit($all));

        return $response;
    }

    protected function sharedCacheable(Response $response): bool
    {
        $cacheControl = strtolower((string) $response->headers->get('Cache-Control', ''));

        return ! str_contains($cacheControl, 'private') && ! str_contains($cacheControl, 'no-store');
    }

    /**
     * Joins as many tags as fit in the header limit, in the order they were added.
     *
     * @param  list<string>  $tags
     */
    protected function fit(array $tags): string
    {
        $value = '';

        foreach ($tags as $tag) {
            $next = $value === '' ? $tag : $value.','.$tag;

            if (strlen($next) > self::MAX_HEADER_BYTES) {
                break;
            }

            $value = $next;
        }

        return $value;
    }
}
