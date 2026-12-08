<?php

namespace App\Plugins\Freports;

use Illuminate\Support\ServiceProvider;

class FreportsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/database/migrations');
        $this->loadViewsFrom(__DIR__.'/Resources/views', 'freports');
    }
}