<?php

return [

    /*
    | Master switch. The package only talks to Cloudflare when this is true AND both the zone ID and
    | the API token are set, so local and test environments without keys never send a request.
    */
    'enabled' => (bool) env('CLOUDFLARE_CACHE_ENABLED', true),

    /*
    | The zone to purge (Cloudflare dashboard: the domain overview, "Zone ID").
    */
    'zone_id' => env('CLOUDFLARE_CACHE_ZONE_ID'),

    /*
    | An API token with only "Zone > Cache Purge" (and "Zone > Zone > Read" for the verify command)
    | on this one zone. The token is read at run time and never stored in queued jobs or messages.
    */
    'api_token' => env('CLOUDFLARE_CACHE_API_TOKEN'),

    'base_url' => env('CLOUDFLARE_CACHE_BASE_URL', 'https://api.cloudflare.com/client/v4'),

    // Seconds for one HTTP request to Cloudflare.
    'timeout' => (int) env('CLOUDFLARE_CACHE_TIMEOUT', 10),

    // Extra HTTP attempts on connection errors, 429 and 5xx answers, with a pause between them.
    'retries' => (int) env('CLOUDFLARE_CACHE_RETRIES', 2),
    'retry_sleep_ms' => (int) env('CLOUDFLARE_CACHE_RETRY_SLEEP_MS', 500),

    /*
    | Where queued purges go. Null means the application default.
    | "tries" and "backoff" (seconds) apply to the queued job.
    */
    'queue' => [
        'connection' => env('CLOUDFLARE_CACHE_QUEUE_CONNECTION'),
        'name' => env('CLOUDFLARE_CACHE_QUEUE'),
        'tries' => (int) env('CLOUDFLARE_CACHE_QUEUE_TRIES', 5),
        'backoff' => [10, 60, 300],
    ],

    /*
    | How many URLs, tags, hosts or prefixes go in one purge request. 30 is the limit on most plans;
    | raise it only if your plan allows more (Enterprise allows 500 URLs per request).
    */
    'batch_size' => (int) env('CLOUDFLARE_CACHE_BATCH_SIZE', 30),

    /*
    | A queued "purge everything" waits this many seconds and every other request for it in that time
    | is dropped, so many triggers in a minute send one request. 0 sends it at once (still de-duplicated
    | while it waits in the queue).
    */
    'purge_everything_debounce_seconds' => (int) env('CLOUDFLARE_CACHE_DEBOUNCE', 60),

    /*
    | Queue a (debounced) "purge everything" whenever a Laravel cache store is flushed,
    | for example by "php artisan cache:clear".
    */
    'purge_on_cache_flush' => (bool) env('CLOUDFLARE_CACHE_PURGE_ON_CACHE_FLUSH', false),

    /*
    | Response header for the tags collected with CloudflareCache::tag(). Cloudflare reads
    | "Cache-Tag" and removes it before the response reaches the visitor.
    */
    'tag_header' => 'Cache-Tag',

    /*
    | Write the tag header only on responses a shared cache may store (no "private" or "no-store"
    | in Cache-Control). Set to false if a Cloudflare Cache Rule overrides the origin headers.
    */
    'tag_only_cacheable' => true,

];
