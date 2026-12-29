# Laravel Cloudflare Cache (beta)

**English** | [Български](README.bg.md)

[![tests](https://github.com/mgknetcom/laravel-cloudflare-cache/actions/workflows/tests.yml/badge.svg)](https://github.com/mgknetcom/laravel-cloudflare-cache/actions/workflows/tests.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)
![Status: beta](https://img.shields.io/badge/status-beta-orange.svg)

> This package is in beta testing. The API may still change before 1.0.

Purge the Cloudflare cache of one zone from Laravel: everything, URLs, cache tags, hosts or prefixes.
Purges can be sent now or from the queue; "purge everything" is debounced, so many triggers in a minute
send one request. Responses can carry cache tags, and a fake makes application tests easy.

It uses the Laravel HTTP client and has no Guzzle requirement of its own.

## Install

Requires PHP 8.3 to 8.5 and Laravel 12 (12.25 or newer) or 13.

```bash
composer require mgknetcom/laravel-cloudflare-cache
php artisan vendor:publish --tag=cloudflare-cache-config
```

## Configuration

```dotenv
CLOUDFLARE_CACHE_ZONE_ID=your-zone-id
CLOUDFLARE_CACHE_API_TOKEN=your-api-token
```

Nothing is sent to Cloudflare until both are set, so local and test environments need no keys. All keys
in `config/cloudflare-cache.php`:

| Key | Env | Default | Meaning |
|---|---|---|---|
| `enabled` | `CLOUDFLARE_CACHE_ENABLED` | `true` | Master switch. Purges are also skipped while the zone or the token is missing. |
| `zone_id` | `CLOUDFLARE_CACHE_ZONE_ID` | | Zone ID from the domain overview in the Cloudflare dashboard. |
| `api_token` | `CLOUDFLARE_CACHE_API_TOKEN` | | API token, see below. Read at run time, never put in jobs, logs or exception messages. |
| `base_url` | `CLOUDFLARE_CACHE_BASE_URL` | `https://api.cloudflare.com/client/v4` | API base URL. |
| `timeout` | `CLOUDFLARE_CACHE_TIMEOUT` | `10` | Seconds per HTTP request. |
| `retries` | `CLOUDFLARE_CACHE_RETRIES` | `2` | Extra attempts on connection errors, 429 and 5xx. |
| `retry_sleep_ms` | `CLOUDFLARE_CACHE_RETRY_SLEEP_MS` | `500` | Pause between attempts. |
| `queue.connection` | `CLOUDFLARE_CACHE_QUEUE_CONNECTION` | app default | Queue connection for queued purges. |
| `queue.name` | `CLOUDFLARE_CACHE_QUEUE` | app default | Queue name. |
| `queue.tries` | `CLOUDFLARE_CACHE_QUEUE_TRIES` | `5` | Job attempts. |
| `queue.backoff` | | `[10, 60, 300]` | Seconds between job attempts. |
| `batch_size` | `CLOUDFLARE_CACHE_BATCH_SIZE` | `30` | Items per purge request (the limit on most plans). |
| `purge_everything_debounce_seconds` | `CLOUDFLARE_CACHE_DEBOUNCE` | `60` | Wait before a queued "purge everything"; other calls in that time are dropped. |
| `purge_on_cache_flush` | `CLOUDFLARE_CACHE_PURGE_ON_CACHE_FLUSH` | `false` | Queue a debounced "purge everything" on `Cache::clear()` and `php artisan cache:clear`. |
| `tag_header` | | `Cache-Tag` | Response header for cache tags. |
| `tag_only_cacheable` | | `true` | Write tags only on responses without `private` or `no-store`. |

### API token

In the Cloudflare dashboard open My Profile, API Tokens, Create Token, Create Custom Token, and give it:

- Permissions: **Zone > Cache Purge > Purge**, and **Zone > Zone > Read** (used only by `cloudflare-cache:verify`).
- Zone Resources: **Include > Specific zone >** your domain.

Nothing else. Check it with `php artisan cloudflare-cache:verify`.

## Usage

```php
use Mgknetcom\CloudflareCache\Facades\CloudflareCache;

CloudflareCache::purgeEverything();
CloudflareCache::purgeUrls(['https://www.example.com/ads', '/ad/15-bike']); // a path is joined to app.url
// URLs are sent as the cache sees them: lower case host, punycode for international domains
// (needs ext-intl), percent encoded non ASCII path, no #fragment.
CloudflareCache::purgeTags(['cat-45', 'user-7']);
CloudflareCache::purgeHosts(['static.example.com']);
CloudflareCache::purgePrefixes(['www.example.com/blog']);
```

Input is trimmed, checked and de-duplicated (tags without case, like Cloudflare does), and long lists
are split into requests of `batch_size`. Each call returns a `PurgeResult` with `ok`, `skipped`, `ids`
(Cloudflare purge IDs), `errors`, `requests` and the normalised `items`. When the package is disabled
or the list is empty nothing is sent and `skipped` is true.

Errors:

- `InvalidPurgeTarget` (an `InvalidArgumentException`): a value Cloudflare would refuse, thrown before
  any request.
- `CloudflareCacheException`: Cloudflare answered with an error or could not be reached. It has
  `status`, `errors` (code and message) and `errorCodes()`. The token never appears in it.

Purge by tag, host and prefix was Enterprise only for a long time and Cloudflare has since opened it to
more plans. Check that your plan allows it, and its limits, in the
[Cloudflare docs](https://developers.cloudflare.com/cache/how-to/purge-cache/) before you rely on it.

## Queue

```php
CloudflareCache::queue()->purgeUrls(['/ads']);
CloudflareCache::queue()->purgeEverything();
```

Each call validates now and queues a `PurgeCloudflareCache` job, which holds only the purge type and the
list. The same list is not queued twice while it waits (the lock is released when the job starts, so a
change made during a purge queues a new one). A queued "purge everything" waits
`purge_everything_debounce_seconds` first, so many calls in that time send one request. The methods
return `true` when a job was queued. A failed job is retried with backoff; the final failure is logged as
a warning without the token.

## Commands

```bash
php artisan cloudflare-cache:purge --all
php artisan cloudflare-cache:purge --url=/ads --url=/ad/15-bike --tag=cat-45 --sync
php artisan cloudflare-cache:purge --host=static.example.com --prefix=www.example.com/blog
php artisan cloudflare-cache:verify
```

`purge` queues by default; `--sync` sends now. `verify` checks that the token is active
(`/user/tokens/verify`) and can read the zone (`/zones/{zone}`), and never prints the token. An
account owned token is verified at a different endpoint, so for one of those only the zone check counts.

## Cache tags

Tag a response while it is built, then purge by tag when the data changes:

```php
// routes/web.php
Route::get('/ads', AdsController::class)->middleware('cloudflare.tags:ads');

// in the controller or a view composer
CloudflareCache::tag('cat-45', 'user-7');

// when an ad in category 45 changes
CloudflareCache::queue()->purgeTags(['cat-45']);
```

The `cloudflare.tags` middleware (`AddCacheTags`) writes the collected tags and its parameters into the
`Cache-Tag` header, comma separated, de-duplicated and cut to the 16 KB Cloudflare reads. It does this
only for successful GET and HEAD responses that a shared cache may store (no `private` or `no-store`);
set `tag_only_cacheable` to `false` if a Cloudflare Cache Rule ignores the origin headers. Cloudflare
removes the header before the response reaches the visitor.

## Testing

```php
use Mgknetcom\CloudflareCache\Facades\CloudflareCache;

CloudflareCache::fake();

// ... the code under test ...

CloudflareCache::assertPurgedUrls(['/ads']);
CloudflareCache::assertPurgedTags(['cat-45']);
CloudflareCache::assertPurgedHosts(['static.example.com']);
CloudflareCache::assertPurgedPrefixes(['www.example.com/blog']);
CloudflareCache::assertPurgedEverything();
CloudflareCache::assertNothingPurged();
```

The fake sends nothing, works without keys, still validates input, and records queued purges at once
(`$fake->purges()` lists every call with a `queued` flag).

## A note on the Cloudflare side

Cloudflare does not cache HTML by default. To cache public pages, add a Cache Rule (Caching, Cache
Rules) that marks them eligible for cache, and bypass the cache when a session or login cookie is
present so signed in users never get a shared page. Keep the origin `Cache-Control` short (for example
`public, max-age=60`) and purge on changes with this package.

## Developing the package

`composer check` runs everything CI runs, on the local PHP: `composer validate`, Pint, Larastan, the
docs check, the tests and `composer audit`. `composer install` turns on a pre-push hook that runs it
before every `git push` (skip once with `git push --no-verify`). `composer deps` lists outdated
dependencies. GitHub Actions runs only for pull requests, tags (releases) and by hand.

## Security

Report a vulnerability privately, not in a public issue: [SECURITY.md](SECURITY.md).

## License

MIT. See [LICENSE](LICENSE).
