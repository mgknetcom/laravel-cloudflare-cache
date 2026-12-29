<?php

declare(strict_types=1);

namespace Mgknetcom\CloudflareCache\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Mgknetcom\CloudflareCache\CloudflareCache;
use Mgknetcom\CloudflareCache\Exceptions\CloudflareCacheException;
use Mgknetcom\CloudflareCache\PurgeType;
use Throwable;

/**
 * Sends one purge from the queue. The payload holds only the purge type and the list; the API token
 * is read from the config when the job runs.
 *
 * Unique until processing: while a job with the same list waits in the queue, the same purge is not
 * queued again. The lock is released when the job starts, so a change made during the purge queues a
 * new one. "Purge everything" also waits the debounce time first, which turns many calls into one.
 */
class PurgeCloudflareCache implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use InteractsWithQueue, Queueable;

    public int $tries;

    public int $debounceSeconds;

    /** @var list<int> */
    protected array $backoffSeconds;

    /**
     * @param  list<string>  $items  normalised
     */
    public function __construct(
        public PurgeType $type,
        public array $items = [],
    ) {
        $config = config('cloudflare-cache.queue');
        $config = is_array($config) ? $config : [];

        $this->tries = max(1, is_numeric($config['tries'] ?? null) ? (int) $config['tries'] : 5);
        $backoff = is_array($config['backoff'] ?? null) ? $config['backoff'] : [10, 60, 300];
        $this->backoffSeconds = array_values(array_map(fn (mixed $s): int => is_numeric($s) ? (int) $s : 0, $backoff));

        $debounce = config('cloudflare-cache.purge_everything_debounce_seconds', 60);
        $this->debounceSeconds = max(0, is_numeric($debounce) ? (int) $debounce : 60);

        $connection = $config['connection'] ?? null;
        $queue = $config['name'] ?? null;
        $this->onConnection(is_string($connection) && $connection !== '' ? $connection : null);
        $this->onQueue(is_string($queue) && $queue !== '' ? $queue : null);
    }

    public function handle(CloudflareCache $cache): void
    {
        $cache->purge($this->type, $this->items);
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return $this->backoffSeconds;
    }

    public function uniqueId(): string
    {
        return $this->type->value.':'.hash('xxh128', implode("\n", $this->items));
    }

    /**
     * Upper bound for the lock, in case the job is lost: it is normally released when the job starts.
     */
    public function uniqueFor(): int
    {
        return ($this->type === PurgeType::Everything ? $this->debounceSeconds : 0) + 300;
    }

    public function failed(?Throwable $e): void
    {
        $token = config('cloudflare-cache.api_token');

        Log::warning('Cloudflare cache purge failed', [
            'type' => $this->type->label(),
            'count' => count($this->items),
            'error' => $e === null ? null : CloudflareCacheException::redact($e->getMessage(), is_string($token) ? $token : null),
            'codes' => $e instanceof CloudflareCacheException ? $e->errorCodes() : [],
        ]);
    }

    public function displayName(): string
    {
        return 'Cloudflare cache purge ('.$this->type->label().')';
    }
}
