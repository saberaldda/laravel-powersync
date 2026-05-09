<?php

namespace Saberaldda\LaravelPowerSync;

use Illuminate\Support\ServiceProvider;
use Saberaldda\LaravelPowerSync\Console\Commands\GenerateKeysCommand;
use Saberaldda\LaravelPowerSync\Console\Commands\InstallCommand;
use Saberaldda\LaravelPowerSync\Console\Commands\SyncStreamsCommand;
use Saberaldda\LaravelPowerSync\Services\JwtService;
use Saberaldda\LaravelPowerSync\Services\SyncStreamsGenerator;
use Saberaldda\LaravelPowerSync\Services\UploadProcessor;

class PowerSyncServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/powersync.php', 'powersync');

        $this->app->singleton(PowerSyncManager::class);

        $this->app->singleton(JwtService::class);

        $this->app->singleton(UploadProcessor::class, function ($app) {
            return new UploadProcessor($app->make(PowerSyncManager::class));
        });

        $this->app->singleton(SyncStreamsGenerator::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/powersync.php' => config_path('powersync.php'),
            ], 'powersync-config');

            $this->publishes([
                __DIR__.'/../routes/powersync.php' => base_path('routes/powersync.php'),
            ], 'powersync-routes');

            $this->commands([
                GenerateKeysCommand::class,
                InstallCommand::class,
                SyncStreamsCommand::class,
            ]);
        }

        if (config('powersync.register_routes', true)) {
            $this->loadRoutesFrom(__DIR__.'/../routes/powersync.php');
        }
    }
}
