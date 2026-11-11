<?php

namespace App\Providers;

use App\Services\AppSchemaService;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The app-schema service owns the only SQL identifiers in the
        // application; it takes its schema from config and validates it there.
        $this->app->singleton(
            AppSchemaService::class,
            fn () => new AppSchemaService((string) config('alinova.app_schema', 'app')),
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
