<?php

namespace App\Plugins\Freports\Support;

use App\Plugins\Freports\FreportsPlugin;
use Filament\Facades\Filament;

/**
 * Suggests a column format from a field's name and type, for columns as they are added.
 */
class AutoFormat
{
    public const DEFAULT_OPTIONS = [
        'enabled' => true,
        'currency_symbol' => '$',
    ];

    protected const CURRENCY_NAMES = ['price', 'cost', 'amount', 'total', 'subtotal', 'balance', 'fee', 'tax', 'salary', 'revenue'];

    protected const BADGE_NAMES = ['status', 'state', 'stage', 'type'];

    /**
     * @param  array{name: string, type: string}  $field  A field from source discovery
     * @param  array{enabled?: bool, currency_symbol?: string}|null  $options  Null reads the current panel's plugin settings
     * @return array<string, mixed>
     */
    public static function suggest(array $field, ?array $options = null): array
    {
        $options = [...self::DEFAULT_OPTIONS, ...($options ?? static::options())];

        if (! $options['enabled']) {
            return [];
        }

        // Match on the last segment, so "category.price" matches "price"
        $segments = explode('.', (string) ($field['name'] ?? ''));
        $name = strtolower((string) end($segments));
        $type = $field['type'] ?? null;

        $currency = ['decimals' => 2, 'thousands' => true, 'prefix' => $options['currency_symbol']];

        return match (true) {
            $type === 'number' && static::isNamed($name, self::CURRENCY_NAMES) => $currency,
            $type === 'number' && str_ends_with($name, '_cents') => [...$currency, 'divide_by' => 100],
            $type === 'number' && (str_ends_with($name, '_percent') || str_ends_with($name, '_rate') || $name === 'percentage') => ['decimals' => 1, 'suffix' => '%'],
            $type === 'date' && str_ends_with($name, '_at') => ['date' => 'datetime'],
            $type === 'date' && (str_ends_with($name, '_date') || str_ends_with($name, '_on')) => ['date' => 'date'],
            in_array($type, ['text', 'enum'], true) && in_array($name, self::BADGE_NAMES, true) => ['badge' => true, 'color' => 'gray'],
            $type === 'text' && static::isNamed($name, ['email', 'url']) => ['copyable' => true],
            default => [],
        };
    }

    /**
     * Settings from the current panel's FreportsPlugin, or the defaults.
     *
     * @return array{enabled: bool, currency_symbol: string}
     */
    public static function options(): array
    {
        $panel = Filament::getCurrentOrDefaultPanel();
        $plugin = $panel?->hasPlugin('freports') ? $panel->getPlugin('freports') : null;

        if (! $plugin instanceof FreportsPlugin) {
            return self::DEFAULT_OPTIONS;
        }

        return [
            'enabled' => $plugin->isAutoFormattingEnabled(),
            'currency_symbol' => $plugin->getCurrencySymbol(),
        ];
    }

    /**
     * The name is one of the words, or ends with "_<word>" (unit_price).
     *
     * @param  list<string>  $words
     */
    protected static function isNamed(string $name, array $words): bool
    {
        foreach ($words as $word) {
            if ($name === $word || str_ends_with($name, '_'.$word)) {
                return true;
            }
        }

        return false;
    }
}
