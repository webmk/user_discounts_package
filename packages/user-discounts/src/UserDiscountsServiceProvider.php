<?php

namespace Acme\UserDiscounts;

use Illuminate\Support\ServiceProvider;
use Acme\UserDiscounts\DiscountService;
use Illuminate\Support\Facades\App;

class UserDiscountsServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/user_discounts.php' => $this->app->configPath('user_discounts.php'),
        ], 'config');

        $this->mergeConfigFrom(__DIR__.'/../config/user_discounts.php', 'user_discounts');

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }

    public function register(): void
    {
        $this->app->singleton(DiscountService::class, function ($app) {
            return new DiscountService($app['db']->connection(), $app['events']);
        });
    }
}


