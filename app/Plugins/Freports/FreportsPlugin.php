<?php

namespace App\Plugins\Freports;

use Filament\Contracts\Plugin;
use App\Plugins\Freports\Resources\ReportResource;
use Filament\Panel;

class FreportsPlugin implements Plugin
{
    public static function make(): static
    {
        return app(static::class);
    }

    public function getId(): string
    {
        return 'freports';
    }

    public function register(Panel $panel): void
    {
        $panel->resources([
            ReportResource::class,
        ]);
    }

    public function boot(Panel $panel): void
    {
        //
    }
}