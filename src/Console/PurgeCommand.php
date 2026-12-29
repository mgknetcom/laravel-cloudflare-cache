<?php

declare(strict_types=1);

namespace Mgknetcom\CloudflareCache\Console;

use Illuminate\Console\Command;
use Mgknetcom\CloudflareCache\CloudflareCache;
use Mgknetcom\CloudflareCache\Exceptions\CloudflareCacheException;
use Mgknetcom\CloudflareCache\Exceptions\InvalidPurgeTarget;
use Mgknetcom\CloudflareCache\PurgeType;

class PurgeCommand extends Command
{
    protected $signature = 'cloudflare-cache:purge
        {--all : Purge everything in the zone}
        {--url=* : A full URL or a path such as /about}
        {--tag=* : A cache tag}
        {--host=* : A host name}
        {--prefix=* : A prefix such as www.example.com/blog}
        {--sync : Send now instead of queueing}';

    protected $description = 'Purge the Cloudflare cache: everything, or URLs, tags, hosts and prefixes';

    public function handle(CloudflareCache $cache): int
    {
        $targets = array_filter([
            PurgeType::Urls->value => $this->list('url'),
            PurgeType::Tags->value => $this->list('tag'),
            PurgeType::Hosts->value => $this->list('host'),
            PurgeType::Prefixes->value => $this->list('prefix'),
        ]);

        if ($this->option('all') && $targets !== []) {
            $this->error('--all cannot be combined with --url, --tag, --host or --prefix.');

            return self::FAILURE;
        }

        if (! $this->option('all') && $targets === []) {
            $this->error('Give --all, or at least one --url, --tag, --host or --prefix.');

            return self::FAILURE;
        }

        if (! $cache->enabled()) {
            $this->warn('Cloudflare cache is disabled or not configured (CLOUDFLARE_CACHE_ZONE_ID, CLOUDFLARE_CACHE_API_TOKEN). Nothing was sent.');

            return self::SUCCESS;
        }

        $jobs = $this->option('all') ? [PurgeType::Everything->value => []] : $targets;

        try {
            foreach ($jobs as $type => $items) {
                $this->purge($cache, PurgeType::from($type), $items);
            }
        } catch (CloudflareCacheException|InvalidPurgeTarget $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * @param  list<string>  $items
     */
    protected function purge(CloudflareCache $cache, PurgeType $type, array $items): void
    {
        $what = $type === PurgeType::Everything ? 'everything' : count($cache->normalize($type, $items)).' '.$type->label();

        if (! $this->option('sync')) {
            $queued = $cache->queue()->dispatch($type, $items);
            $this->info($queued ? "Queued purge of {$what}." : "A purge of {$what} is already waiting in the queue.");

            return;
        }

        $result = $cache->purge($type, $items);
        $ids = $result->ids === [] ? '' : ' (id '.implode(', ', $result->ids).')';
        $this->info("Purged {$what} in {$result->requests} request(s){$ids}.");
    }

    /**
     * @return list<string>
     */
    protected function list(string $option): array
    {
        $values = $this->option($option);

        return is_array($values) ? array_values(array_filter($values, 'is_string')) : [];
    }
}
