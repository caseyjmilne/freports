<?php

namespace App\Plugins\Freports\Filters;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Relative date periods ("last 30 days", "this quarter"), resolved against a given "now".
 */
class RelativePeriod
{
    public const PERIODS = [
        'today' => 'Today',
        'yesterday' => 'Yesterday',
        'this_week' => 'This week',
        'last_week' => 'Last week',
        'last_7_days' => 'Last 7 days',
        'last_30_days' => 'Last 30 days',
        'last_90_days' => 'Last 90 days',
        'this_month' => 'This month',
        'last_month' => 'Last month',
        'this_quarter' => 'This quarter',
        'last_quarter' => 'Last quarter',
        'this_year' => 'This year',
        'last_year' => 'Last year',
    ];

    /**
     * Inclusive start and end dates, both at the start of the day.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function resolve(string $period, CarbonInterface $now): array
    {
        $today = CarbonImmutable::instance($now)->startOfDay();

        return match ($period) {
            'today' => [$today, $today],
            'yesterday' => [$today->subDay(), $today->subDay()],
            'this_week' => [
                $today->startOfWeek(CarbonInterface::MONDAY),
                $today->endOfWeek(CarbonInterface::SUNDAY)->startOfDay(),
            ],
            'last_week' => [
                $today->subWeek()->startOfWeek(CarbonInterface::MONDAY),
                $today->subWeek()->endOfWeek(CarbonInterface::SUNDAY)->startOfDay(),
            ],
            'last_7_days' => [$today->subDays(6), $today],
            'last_30_days' => [$today->subDays(29), $today],
            'last_90_days' => [$today->subDays(89), $today],
            'this_month' => [$today->startOfMonth(), $today->endOfMonth()->startOfDay()],
            'last_month' => [
                $today->startOfMonth()->subMonthNoOverflow(),
                $today->startOfMonth()->subMonthNoOverflow()->endOfMonth()->startOfDay(),
            ],
            'this_quarter' => [$today->firstOfQuarter(), $today->lastOfQuarter()],
            'last_quarter' => [
                $today->firstOfQuarter()->subMonthsNoOverflow(3),
                $today->firstOfQuarter()->subMonthsNoOverflow(3)->lastOfQuarter(),
            ],
            'this_year' => [$today->startOfYear(), $today->endOfYear()->startOfDay()],
            'last_year' => [
                $today->subYearNoOverflow()->startOfYear(),
                $today->subYearNoOverflow()->endOfYear()->startOfDay(),
            ],
            default => throw new InvalidArgumentException("Unknown period [{$period}]."),
        };
    }
}
