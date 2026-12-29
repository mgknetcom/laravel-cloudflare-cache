# Changelog

All notable changes to this package are listed here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- `SECURITY.md`: private reporting through GitHub, what is in scope.
- `composer check` (every CI check, locally) and a pre-push hook that runs it, turned on by `composer install`.
  GitHub Actions no longer runs on every push to `main`.
- `composer deps`: outdated direct dependencies and security advisories, run locally (no Dependabot, to save CI minutes).
- Release workflow: a pushed `vX.Y.Z` tag becomes a GitHub Release with its `CHANGELOG.md` section,
  after every check passes; a tag without changelog notes fails. The tests workflow no longer runs
  a second time on tags.

## [0.1.1] - 2026-12-29

### Fixed

- URLs are purged in the form the cache sees: lower case scheme and host, international domain names
  in ASCII (punycode, with `ext-intl`), non ASCII characters of the path and query percent encoded,
  no fragment. Before, `HTTPS://Example.com/a`, `https://example.com/a#top` or a raw Cyrillic path
  did not match the cached page. Hosts and prefixes get the same host handling.

### Added

- Tests for these cases, for a failure in a later batch and for a retried job that sends every batch again.

## [0.1.0] - 2026-12-29

### Added

- `CloudflareCache` service and facade: `purgeEverything()`, `purgeUrls()`, `purgeTags()`,
  `purgeHosts()`, `purgePrefixes()` through `POST /zones/{zone}/purge_cache` with a bearer token.
  Input is trimmed, checked and de-duplicated, and split into requests of `batch_size` (30).
- `PurgeResult` with `ok`, `skipped`, `ids`, `errors`, `requests` and the normalised items. Nothing is
  sent while the package is disabled or the zone ID or token is missing.
- `CloudflareCacheException` with the Cloudflare error codes and messages, never the token, and
  `InvalidPurgeTarget` for input Cloudflare would refuse.
- Retries on connection errors, 429 and 5xx answers.
- Queued purges (`CloudflareCache::queue()`) with the `PurgeCloudflareCache` job: unique while it
  waits, retried with backoff, final failure logged without the token. "Purge everything" is debounced.
- Optional queued "purge everything" on `Cache::clear()` and `php artisan cache:clear`
  (`purge_on_cache_flush`).
- Commands `cloudflare-cache:purge` and `cloudflare-cache:verify`.
- `CloudflareCache::tag()` and the `cloudflare.tags` middleware for the `Cache-Tag` header.
- `CloudflareCache::fake()` with `assertPurgedEverything()`, `assertPurgedUrls()`, `assertPurgedTags()`,
  `assertPurgedHosts()`, `assertPurgedPrefixes()` and `assertNothingPurged()`.

[Unreleased]: https://github.com/mgknetcom/laravel-cloudflare-cache/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/mgknetcom/laravel-cloudflare-cache/releases/tag/v0.1.0
