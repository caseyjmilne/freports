<?php

namespace Tests\Unit\Freports;

use App\Plugins\Freports\Support\AutoFormat;
use PHPUnit\Framework\TestCase;

class AutoFormatTest extends TestCase
{
    protected const OPTIONS = ['enabled' => true, 'currency_symbol' => '$'];

    public function test_currency_names_get_a_currency_format(): void
    {
        $expected = ['decimals' => 2, 'thousands' => true, 'prefix' => '$'];

        $this->assertSame($expected, $this->suggest('price', 'number'));
        $this->assertSame($expected, $this->suggest('unit_price', 'number'));
        $this->assertSame($expected, $this->suggest('Total', 'number'));
    }

    public function test_cents_also_divide_by_100(): void
    {
        $this->assertSame(
            ['decimals' => 2, 'thousands' => true, 'prefix' => '$', 'divide_by' => 100],
            $this->suggest('amount_cents', 'number'),
        );
    }

    public function test_percentages_get_one_decimal_and_a_percent_suffix(): void
    {
        $expected = ['decimals' => 1, 'suffix' => '%'];

        $this->assertSame($expected, $this->suggest('discount_percent', 'number'));
        $this->assertSame($expected, $this->suggest('tax_rate', 'number'));
        $this->assertSame($expected, $this->suggest('percentage', 'number'));
    }

    public function test_dates_ending_in_at_show_date_and_time(): void
    {
        $this->assertSame(['date' => 'datetime'], $this->suggest('published_at', 'date'));
    }

    public function test_dates_ending_in_date_or_on_show_the_date(): void
    {
        $this->assertSame(['date' => 'date'], $this->suggest('due_date', 'date'));
        $this->assertSame(['date' => 'date'], $this->suggest('starts_on', 'date'));
    }

    public function test_status_like_names_become_gray_badges(): void
    {
        $expected = ['badge' => true, 'color' => 'gray'];

        $this->assertSame($expected, $this->suggest('status', 'text'));
        $this->assertSame($expected, $this->suggest('stage', 'enum'));
    }

    public function test_emails_and_urls_are_copyable(): void
    {
        $this->assertSame(['copyable' => true], $this->suggest('email', 'text'));
        $this->assertSame(['copyable' => true], $this->suggest('billing_email', 'text'));
        $this->assertSame(['copyable' => true], $this->suggest('website_url', 'text'));
    }

    public function test_nested_fields_match_on_their_last_segment(): void
    {
        $this->assertSame(['decimals' => 2, 'thousands' => true, 'prefix' => '$'], $this->suggest('category.price', 'number'));
    }

    public function test_wrong_type_gets_nothing(): void
    {
        $this->assertSame([], $this->suggest('price', 'text'));
        $this->assertSame([], $this->suggest('status', 'number'));
    }

    public function test_no_match_gets_nothing(): void
    {
        $this->assertSame([], $this->suggest('title', 'text'));
        $this->assertSame([], $this->suggest('quantity', 'number'));
    }

    public function test_custom_currency_symbol(): void
    {
        $this->assertSame(
            ['decimals' => 2, 'thousands' => true, 'prefix' => '€'],
            AutoFormat::suggest(['name' => 'price', 'type' => 'number'], ['enabled' => true, 'currency_symbol' => '€']),
        );
    }

    public function test_disabled_suggests_nothing(): void
    {
        $options = ['enabled' => false, 'currency_symbol' => '$'];

        foreach ([['price', 'number'], ['published_at', 'date'], ['status', 'text'], ['email', 'text']] as [$name, $type]) {
            $this->assertSame([], AutoFormat::suggest(['name' => $name, 'type' => $type], $options));
        }
    }

    protected function suggest(string $name, string $type): array
    {
        return AutoFormat::suggest(['name' => $name, 'type' => $type], self::OPTIONS);
    }
}
