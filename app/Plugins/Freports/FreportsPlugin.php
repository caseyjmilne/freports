<?php

namespace App\Plugins\Freports;

use App\Plugins\Freports\Resources\ReportResource;
use Filament\Contracts\Plugin;
use Filament\Panel;

class FreportsPlugin implements Plugin
{
    protected bool $autoFormatting = true;

    protected string $currencySymbol = '$';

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

    /**
     * Suggest a format (currency, dates, badges...) when a column is added in the builder.
     */
    public function autoFormatting(bool $enabled = true): static
    {
        $this->autoFormatting = $enabled;

        return $this;
    }

    public function isAutoFormattingEnabled(): bool
    {
        return $this->autoFormatting;
    }

    /**
     * Prefix used for suggested currency formats.
     */
    public function currencySymbol(string $symbol = '$'): static
    {
        $this->currencySymbol = $symbol;

        return $this;
    }

    public function getCurrencySymbol(): string
    {
        return $this->currencySymbol;
    }
}
