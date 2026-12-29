<?php

namespace Mgknetcom\CloudflareCache\Tests;

use Illuminate\Support\Facades\Http;
use Mgknetcom\CloudflareCache\CloudflareCacheServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    public const ZONE = '023e105f4ecef8ad9ca31a8372d0c353';

    public const TOKEN = 'cf-secret-token-1234567890';

    protected function setUp(): void
    {
        parent::setUp();

        // No test may reach the real Cloudflare API.
        Http::preventStrayRequests();
    }

    protected function getPackageProviders($app): array
    {
        return [CloudflareCacheServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.url', 'https://www.example.com');
        $app['config']->set('cache.default', 'array');
        $app['config']->set('queue.default', 'sync');
        $app['config']->set('cloudflare-cache.zone_id', self::ZONE);
        $app['config']->set('cloudflare-cache.api_token', self::TOKEN);
        $app['config']->set('cloudflare-cache.retry_sleep_ms', 0);
    }
}
