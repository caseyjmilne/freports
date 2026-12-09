<?php

namespace Tests\Unit\Freports;

use App\Plugins\Freports\Support\ValueFormatter;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

class ValueFormatterTest extends TestCase
{
    protected const DATE = '2026-12-08 14:05:09';

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_decimals_thousands_prefix_and_suffix(): void
    {
        $this->assertSame('$1,234.50 USD', ValueFormatter::display(1234.5, 'number', [
            'decimals' => 2,
            'thousands' => true,
            'prefix' => '$',
            'suffix' => ' USD',
        ]));

        $this->assertSame('1234567.9', ValueFormatter::display(1234567.891, 'number', [
            'decimals' => 1,
            'thousands' => false,
        ]));
    }

    public function test_divide_by_100(): void
    {
        $this->assertSame('123.45', ValueFormatter::display(12345, 'number', ['decimals' => 2, 'divide_by' => 100]));
    }

    public function test_export_returns_a_number_without_prefix_or_separators(): void
    {
        $format = ['decimals' => 2, 'thousands' => true, 'prefix' => '$', 'divide_by' => 100];

        $this->assertSame('$1,234.57', ValueFormatter::display(123456.7, 'number', $format));
        $this->assertSame(1234.57, ValueFormatter::export(123456.7, 'number', $format));
    }

    public function test_date_presets(): void
    {
        $this->assertSame('Dec 8, 2026', ValueFormatter::display(self::DATE, 'date', ['date' => 'date']));
        $this->assertSame('Dec 8, 2026 14:05:09', ValueFormatter::display(self::DATE, 'date', ['date' => 'datetime']));
        $this->assertSame('14:05:09', ValueFormatter::display(self::DATE, 'date', ['date' => 'time']));
    }

    public function test_relative_date_displays_relative_and_exports_as_date_and_time(): void
    {
        Carbon::setTestNow('2026-12-11 14:05:09');

        $this->assertSame('3 days ago', ValueFormatter::display(self::DATE, 'date', ['date' => 'relative']));
        $this->assertSame('Dec 8, 2026 14:05:09', ValueFormatter::export(self::DATE, 'date', ['date' => 'relative']));
    }

    public function test_custom_date_format(): void
    {
        $format = ['date' => 'custom', 'custom' => 'Y/m/d'];

        $this->assertSame('2026/12/08', ValueFormatter::display(self::DATE, 'date', $format));
        $this->assertSame('2026/12/08', ValueFormatter::export(self::DATE, 'date', $format));
    }

    public function test_null_displays_as_empty_string(): void
    {
        $this->assertSame('', ValueFormatter::display(null, 'number', ['prefix' => '$']));
        $this->assertSame('', ValueFormatter::display(null, 'date', []));
    }

    public function test_empty_format_reproduces_the_current_default_output(): void
    {
        // Screen: Filament's default numeric() and dateTime()
        $this->assertSame('1,234.568', ValueFormatter::display(1234.5678, 'number', []));
        $this->assertSame('Dec 8, 2026 14:05:09', ValueFormatter::display(self::DATE, 'date', []));

        // Files: values as exported before formatting existed
        $this->assertSame('12.50', ValueFormatter::export('12.50', 'number', []));
        $this->assertSame('2026-12-08 14:05:09', ValueFormatter::export(Carbon::parse(self::DATE), 'date', []));
        $this->assertSame(self::DATE, ValueFormatter::export(self::DATE, 'date', []));
    }
}
