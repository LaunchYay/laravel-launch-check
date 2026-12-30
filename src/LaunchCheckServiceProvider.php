<?php

namespace LaunchYay\LaunchCheck;

use Illuminate\Support\ServiceProvider;

class LaunchCheckServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/launch-check.php', 'launch-check');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([LaunchCheckCommand::class]);
            $this->publishes([__DIR__.'/../config/launch-check.php' => config_path('launch-check.php')], 'launch-check-config');
        }
    }
}
