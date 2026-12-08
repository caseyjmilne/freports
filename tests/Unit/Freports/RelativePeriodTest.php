<?php

namespace Tests\Unit\Freports;

use App\Plugins\Freports\Filters\RelativePeriod;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class RelativePeriodTest extends TestCase
{
    public function test_today_and_yesterday(): void
    {
        $now = CarbonImmutable::parse('2026-12-08 15:30:00');

        $this->assertPeriod('2026-12-08', '2026-12-08', 'today', $now);
        $this->assertPeriod('2026-12-07', '2026-12-07', 'yesterday', $now);
    }

    public function test_last_7_days_includes_today(): void
    {
        $this->assertPeriod('2026-12-02', '2026-12-08', 'last_7_days', CarbonImmutable::parse('2026-12-08 12:00:00'));
    }

    public function test_this_week_runs_monday_to_sunday(): void
    {
        $this->assertPeriod('2026-12-07', '2026-12-13', 'this_week', CarbonImmutable::parse('2026-12-09 12:00:00'));
    }

    public function test_last_month_across_a_year_boundary(): void
    {
        $this->assertPeriod('2025-12-01', '2025-12-31', 'last_month', CarbonImmutable::parse('2026-01-15 12:00:00'));
    }

    public function test_last_quarter_across_a_year_boundary(): void
    {
        $this->assertPeriod('2025-10-01', '2025-12-31', 'last_quarter', CarbonImmutable::parse('2026-02-10 12:00:00'));
    }

    public function test_this_quarter_runs_to_the_end_of_the_quarter(): void
    {
        $this->assertPeriod('2026-10-01', '2026-12-31', 'this_quarter', CarbonImmutable::parse('2026-11-20 12:00:00'));
    }

    public function test_unknown_period_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        RelativePeriod::resolve('next_century', CarbonImmutable::parse('2026-12-08'));
    }

    protected function assertPeriod(string $start, string $end, string $period, CarbonImmutable $now): void
    {
        [$startDate, $endDate] = RelativePeriod::resolve($period, $now);

        $this->assertInstanceOf(CarbonImmutable::class, $startDate);
        $this->assertInstanceOf(CarbonImmutable::class, $endDate);
        $this->assertSame($start.' 00:00:00', $startDate->toDateTimeString());
        $this->assertSame($end.' 00:00:00', $endDate->toDateTimeString());
    }
}
