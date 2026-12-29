<?php

declare(strict_types=1);

namespace Mgknetcom\CloudflareCache;

use Illuminate\Cache\Events\CacheFlushed;
use Illuminate\Contracts\Events\Dispatcher as Events;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Mgknetcom\CloudflareCache\Console\PurgeCommand;
use Mgknetcom\CloudflareCache\Console\VerifyCommand;
use Mgknetcom\CloudflareCache\Http\Middleware\AddCacheTags;
use Mgknetcom\CloudflareCache\Listeners\PurgeOnCacheFlush;

class CloudflareCacheServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/cloudflare-cache.php', 'cloudflare-cache');

        $this->app->singleton(CloudflareClient::class);
        $this->app->singleton(CloudflareCache::class);
        $this->app->alias(CloudflareCache::class, 'cloudflare-cache');
        $this->app->scoped(TagCollector::class);
    }

    public function boot(): void
    {
        $this->app->make(Events::class)->listen([CacheFlushed::class, 'cache:cleared'], PurgeOnCacheFlush::class);

        $this->callAfterResolving('router', function (Router $router): void {
            $router->aliasMiddleware('cloudflare.tags', AddCacheTags::class);
        });

        if ($this->app->runningInConsole()) {
            $this->commands([PurgeCommand::class, VerifyCommand::class]);

            $this->publishes([
                __DIR__.'/../config/cloudflare-cache.php' => $this->app->configPath('cloudflare-cache.php'),
            ], 'cloudflare-cache-config');
        }
    }
}
