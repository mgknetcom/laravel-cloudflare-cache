<?php

declare(strict_types=1);

namespace Mgknetcom\CloudflareCache\Console;

use Illuminate\Console\Command;
use Mgknetcom\CloudflareCache\CloudflareCache;
use Mgknetcom\CloudflareCache\Exceptions\CloudflareCacheException;

class VerifyCommand extends Command
{
    protected $signature = 'cloudflare-cache:verify';

    protected $description = 'Check that the Cloudflare API token is active and can read the configured zone';

    public function handle(CloudflareCache $cache): int
    {
        $client = $cache->client();

        if (! $client->configured()) {
            $this->error('Not configured: set CLOUDFLARE_CACHE_ZONE_ID and CLOUDFLARE_CACHE_API_TOKEN.');

            return self::FAILURE;
        }

        if (! $cache->enabled()) {
            $this->warn('CLOUDFLARE_CACHE_ENABLED is false: purges are skipped until it is turned on.');
        }

        $ok = true;

        try {
            $token = $client->verifyToken();
            $status = is_string($token['status'] ?? null) ? $token['status'] : 'unknown';
            $this->info("Token: {$status}");
            $ok = $status === 'active';
        } catch (CloudflareCacheException $e) {
            $this->error('Token: '.$e->getMessage());
            $this->line('An account owned token is checked at /accounts/{account_id}/tokens/verify instead; the zone check below still applies.');
            $ok = false;
        }

        try {
            $zone = $client->zone();
            $name = is_string($zone['name'] ?? null) ? $zone['name'] : $client->zoneId();
            $status = is_string($zone['status'] ?? null) ? $zone['status'] : 'unknown';
            $plan = is_array($zone['plan'] ?? null) && is_string($zone['plan']['name'] ?? null) ? ', plan '.$zone['plan']['name'] : '';
            $this->info("Zone: {$name} ({$status}{$plan})");
        } catch (CloudflareCacheException $e) {
            $this->error('Zone: '.$e->getMessage());
            $ok = false;
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
