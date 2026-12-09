<?php

namespace App\Plugins\Freports\Support;

use BackedEnum;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\IconPosition;
use Filament\Support\Enums\TextSize;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use UnitEnum;

/**
 * Applies a column's display options (text, style, badge, copy) to a Filament table column.
 * Display only: exports never use this.
 */
class ColumnStyler
{
    public const COLORS = [
        'primary' => 'Primary',
        'success' => 'Success',
        'warning' => 'Warning',
        'danger' => 'Danger',
        'info' => 'Info',
        'gray' => 'Gray',
    ];

    public const SIZES = [
        'sm' => 'Small',
        'md' => 'Medium',
        'lg' => 'Large',
    ];

    public const WEIGHTS = [
        'normal' => 'Normal',
        'medium' => 'Medium',
        'semibold' => 'Semibold',
        'bold' => 'Bold',
    ];

    public const ICON_POSITIONS = [
        'before' => 'Before',
        'after' => 'After',
    ];

    /**
     * Field types that support text options and badges.
     */
    public const TEXT_TYPES = ['text', 'enum'];

    public const BADGE_TYPES = ['text', 'enum', 'boolean'];

    protected const DEFAULT_BADGE_COLOR = 'gray';

    public static function apply(Column $column, array $field, array $format): Column
    {
        if (! $column instanceof TextColumn) {
            return $column;
        }

        $type = $field['type'];

        // Text options. Number prefixes and suffixes are applied by ValueFormatter instead.
        if (in_array($type, self::TEXT_TYPES, true)) {
            if (is_numeric($format['limit'] ?? null) && (int) $format['limit'] > 0) {
                $column->limit((int) $format['limit']);
            }

            if (filled($format['prefix'] ?? null)) {
                $column->prefix((string) $format['prefix']);
            }

            if (filled($format['suffix'] ?? null)) {
                $column->suffix((string) $format['suffix']);
            }
        }

        if ($icon = static::icon($format['icon'] ?? null)) {
            $column->icon($icon)->iconPosition(IconPosition::tryFrom((string) ($format['icon_position'] ?? '')) ?? IconPosition::Before);
        }

        $color = array_key_exists($format['color'] ?? '', self::COLORS) ? $format['color'] : null;

        if (in_array($type, self::BADGE_TYPES, true) && ($format['badge'] ?? false)) {
            $map = static::badgeColors($format['badge_colors'] ?? []);
            $default = $color ?? self::DEFAULT_BADGE_COLOR;

            $column
                ->badge()
                ->color(fn (mixed $state): string => $map[strtolower(static::badgeKey($state, $type))] ?? $default);
        } elseif ($color !== null) {
            $column->color($color);
        }

        if ($size = TextSize::tryFrom((string) ($format['size'] ?? ''))) {
            $column->size($size);
        }

        if ($weight = FontWeight::tryFrom((string) ($format['weight'] ?? ''))) {
            $column->weight($weight);
        }

        if ($format['copyable'] ?? false) {
            $column->copyable();
        }

        return $column;
    }

    /**
     * Outlined Heroicons, keyed by name without the "o-" prefix ("envelope").
     *
     * @return array<string, string>
     */
    public static function iconOptions(): array
    {
        return collect(Heroicon::cases())
            ->filter(fn (Heroicon $icon): bool => str_starts_with($icon->value, 'o-'))
            ->mapWithKeys(fn (Heroicon $icon): array => [substr($icon->value, 2) => str($icon->value)->after('o-')->headline()->toString()])
            ->sort()
            ->all();
    }

    protected static function icon(mixed $name): ?Heroicon
    {
        return is_string($name) && $name !== '' ? Heroicon::tryFrom('o-'.$name) : null;
    }

    /**
     * Badge value (lower-cased) → colour, keeping only Filament palette colours.
     *
     * @return array<string, string>
     */
    protected static function badgeColors(mixed $pairs): array
    {
        $map = [];

        foreach (is_array($pairs) ? $pairs : [] as $pair) {
            $value = trim((string) ($pair['value'] ?? ''));
            $color = $pair['color'] ?? null;

            if ($value !== '' && array_key_exists((string) $color, self::COLORS)) {
                $map[strtolower($value)] = $color;
            }
        }

        return $map;
    }

    /**
     * The text a badge value is matched on: what the user sees.
     */
    public static function badgeKey(mixed $state, string $type): string
    {
        return match (true) {
            $type === 'boolean' || is_bool($state) => $state ? 'Yes' : 'No',
            $state instanceof BackedEnum => (string) $state->value,
            $state instanceof UnitEnum => $state->name,
            default => trim((string) $state),
        };
    }
}
