<?php

namespace App\Plugins\Freports\Support;

use BackedEnum;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;
use UnitEnum;

/**
 * Formats report values from a column's format options, for the screen and for files.
 */
class ValueFormatter
{
    public const DATE_PRESETS = [
        'date' => 'Date',
        'datetime' => 'Date and time',
        'time' => 'Time',
        'relative' => 'Relative ("3 days ago")',
        'custom' => 'Custom',
    ];

    public const DIVIDE_BY = [100, 1000];

    /**
     * Matches Filament's default date, date-time and time display formats.
     */
    protected const DATE_FORMATS = [
        'date' => 'M j, Y',
        'datetime' => 'M j, Y H:i:s',
        'time' => 'H:i:s',
    ];

    /**
     * Today's export format for dates with no format set.
     */
    protected const DEFAULT_EXPORT_DATE_FORMAT = 'Y-m-d H:i:s';

    /**
     * For the screen: applies every option. An empty format matches Filament's
     * default numeric() and dateTime() display.
     */
    public static function display(mixed $value, string $type, array $format): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return match ($type) {
            'number' => static::displayNumber($value, $format),
            'date' => static::displayDate($value, $format),
            default => static::scalar($value),
        };
    }

    /**
     * For CSV/XLSX: numbers stay numbers (divide_by and rounding only), dates become
     * strings in the chosen format ("relative" exports as date and time). An empty
     * format matches the exports from before formatting existed.
     */
    public static function export(mixed $value, string $type, array $format): mixed
    {
        if ($value === null) {
            return '';
        }

        return match (true) {
            $type === 'number' => static::exportNumber($value, $format),
            $type === 'date' => static::exportDate($value, $format),
            $value instanceof DateTimeInterface => $value->format(self::DEFAULT_EXPORT_DATE_FORMAT),
            $value instanceof BackedEnum => $value->value,
            $value instanceof UnitEnum => $value->name,
            $type === 'boolean' => $value ? 'Yes' : 'No',
            default => $value,
        };
    }

    protected static function displayNumber(mixed $value, array $format): string
    {
        if (! is_numeric($value)) {
            return static::scalar($value);
        }

        $number = static::divide($value, $format);
        $decimals = static::decimals($format);
        $thousands = (bool) ($format['thousands'] ?? true);

        $formatted = $decimals === null
            ? (string) Number::format($number)
            : number_format((float) $number, $decimals, '.', ',');

        if (! $thousands) {
            $formatted = str_replace(',', '', $formatted);
        }

        return ($format['prefix'] ?? '').$formatted.($format['suffix'] ?? '');
    }

    protected static function exportNumber(mixed $value, array $format): mixed
    {
        if (! is_numeric($value)) {
            return $value;
        }

        $decimals = static::decimals($format);

        // Nothing to apply: keep the value exactly as the database returned it
        if ($decimals === null && ! in_array((int) ($format['divide_by'] ?? 1), self::DIVIDE_BY, true)) {
            return $value;
        }

        $number = static::divide($value, $format);

        return $decimals === null ? $number : round((float) $number, $decimals);
    }

    protected static function displayDate(mixed $value, array $format): string
    {
        $date = Carbon::parse($value);
        $preset = $format['date'] ?? 'datetime';

        return match ($preset) {
            'relative' => $date->diffForHumans(),
            'custom' => $date->translatedFormat(static::customFormat($format)),
            default => $date->translatedFormat(self::DATE_FORMATS[$preset] ?? self::DATE_FORMATS['datetime']),
        };
    }

    protected static function exportDate(mixed $value, array $format): mixed
    {
        $preset = $format['date'] ?? null;

        if ($preset === null) {
            return $value instanceof DateTimeInterface ? $value->format(self::DEFAULT_EXPORT_DATE_FORMAT) : $value;
        }

        $date = Carbon::parse($value);

        return match ($preset) {
            'custom' => $date->translatedFormat(static::customFormat($format)),
            'relative' => $date->translatedFormat(self::DATE_FORMATS['datetime']),
            default => $date->translatedFormat(self::DATE_FORMATS[$preset] ?? self::DATE_FORMATS['datetime']),
        };
    }

    /**
     * The value divided by divide_by. Returns the original value when nothing is divided.
     */
    protected static function divide(mixed $value, array $format): int|float
    {
        $divideBy = (int) ($format['divide_by'] ?? 1);
        $number = $value + 0;

        return in_array($divideBy, self::DIVIDE_BY, true) ? $number / $divideBy : $number;
    }

    protected static function decimals(array $format): ?int
    {
        $decimals = $format['decimals'] ?? null;

        return is_numeric($decimals) ? max(0, min(6, (int) $decimals)) : null;
    }

    protected static function customFormat(array $format): string
    {
        $custom = $format['custom'] ?? '';

        return is_string($custom) && $custom !== '' ? $custom : self::DATE_FORMATS['datetime'];
    }

    protected static function scalar(mixed $value): string
    {
        return match (true) {
            $value instanceof BackedEnum => (string) $value->value,
            $value instanceof UnitEnum => $value->name,
            $value instanceof DateTimeInterface => $value->format(self::DEFAULT_EXPORT_DATE_FORMAT),
            default => (string) $value,
        };
    }
}
