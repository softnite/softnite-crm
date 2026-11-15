<?php

namespace App\Providers;

use Illuminate\Console\Application as Artisan;
use Illuminate\Database\Console\Seeds\SeedCommand;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Never run "migrate:fresh" & co. on the live server by mistake.
        DB::prohibitDestructiveCommands(app()->isProduction());

        // stancl/tenancy's "tenants:seed" inherits Laravel's #[AsCommand('db:seed')] and, on Laravel 13,
        // takes over `db:seed`. Put the real one back (same fix as in Softnite ERP).
        Artisan::starting(function ($artisan) {
            $artisan->add($this->app->make(SeedCommand::class));
        });
    }
}
