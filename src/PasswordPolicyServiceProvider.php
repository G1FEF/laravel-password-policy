<?php

namespace G1FEF\PasswordPolicy;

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
        $this->publishes([
            __DIR__.'/../public' => public_path('vendor/password-policy'),
        ], 'password-policy-assets');
    }
}
