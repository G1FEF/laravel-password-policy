<?php

namespace G1FEF\PasswordPolicy;

use Illuminate\Console\Events\CommandFinished;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\ServiceProvider;

final class PasswordPolicyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/password-policy.php', 'password-policy');
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'password-policy');
        $this->publishes([
            __DIR__.'/../config/password-policy.php' => config_path('password-policy.php'),
        ], 'password-policy-config');
        $this->publishes(MeterAssets::paths(), ['password-policy-assets', 'laravel-assets']);

        // Locked Composer installs run package discovery but skip post-update-cmd.
        if ($this->app->runningInConsole()) {
            $this->app['events']->listen(CommandFinished::class, static function (CommandFinished $event): void {
                if ($event->command === 'package:discover' && $event->exitCode === 0 && MeterAssets::needsPublishing()) {
                    Artisan::call('vendor:publish', ['--tag' => 'password-policy-assets', '--force' => true], $event->output);
                }
            });
        }
    }
}
