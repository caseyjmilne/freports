<?php

namespace Tests\Unit\Freports;

use App\Plugins\Freports\Support\ColumnStyler;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\IconPosition;
use Filament\Support\Enums\TextSize;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Tests\TestCase;

/**
 * Uses the Laravel test case: Filament columns are built through the container.
 */
class ColumnStylerTest extends TestCase
{
    public function test_text_limit_prefix_and_suffix(): void
    {
        $column = $this->styled('text', ['limit' => 20, 'prefix' => '#', 'suffix' => '!']);

        $this->assertSame(20, $column->getCharacterLimit());
        $this->assertSame('#', $column->getPrefix());
        $this->assertSame('!', $column->getSuffix());
    }

    public function test_number_prefix_is_left_to_the_value_formatter(): void
    {
        $column = $this->styled('number', ['prefix' => '$']);

        $this->assertNull($column->getPrefix());
    }

    public function test_icon_and_icon_position(): void
    {
        $column = $this->styled('text', ['icon' => 'envelope', 'icon_position' => 'after']);

        $this->assertSame(Heroicon::OutlinedEnvelope, $column->getIcon('x'));
        $this->assertSame(IconPosition::After, $column->getIconPosition());
    }

    public function test_color_size_and_weight(): void
    {
        $column = $this->styled('text', ['color' => 'danger', 'size' => 'lg', 'weight' => 'semibold']);

        $this->assertSame('danger', $column->getColor('x'));
        $this->assertSame(TextSize::Large, $column->getSize('x'));
        $this->assertSame(FontWeight::SemiBold, $column->getWeight('x'));
    }

    public function test_copyable(): void
    {
        $this->assertTrue($this->styled('text', ['copyable' => true])->isCopyable('x'));
        $this->assertFalse($this->styled('text', [])->isCopyable('x'));
    }

    public function test_badge_colors_map_values_and_fall_back_to_the_default_color(): void
    {
        $column = $this->styled('enum', [
            'badge' => true,
            'color' => 'info',
            'badge_colors' => [
                ['value' => 'published', 'color' => 'success'],
                ['value' => 'draft', 'color' => 'warning'],
            ],
        ]);

        $this->assertTrue($column->isBadge());
        $this->assertSame('success', $column->getColor('published'));
        $this->assertSame('success', $column->getColor('Published'));
        $this->assertSame('info', $column->getColor('archived'));
    }

    public function test_badge_default_color_is_gray_without_a_style_color(): void
    {
        $this->assertSame('gray', $this->styled('text', ['badge' => true])->getColor('anything'));
    }

    public function test_boolean_badges_match_on_yes_and_no(): void
    {
        $column = $this->styled('boolean', [
            'badge' => true,
            'badge_colors' => [['value' => 'Yes', 'color' => 'success'], ['value' => 'No', 'color' => 'danger']],
        ]);

        $this->assertSame('success', $column->getColor(1));
        $this->assertSame('danger', $column->getColor(0));
    }

    public function test_badge_is_ignored_for_number_and_date_fields(): void
    {
        $this->assertFalse($this->styled('number', ['badge' => true])->isBadge());
        $this->assertFalse($this->styled('date', ['badge' => true])->isBadge());
    }

    public function test_an_empty_format_changes_nothing(): void
    {
        $column = $this->styled('text', []);

        $this->assertFalse($column->isBadge());
        $this->assertNull($column->getCharacterLimit());
        $this->assertNull($column->getColor('x'));
        $this->assertNull($column->getIcon('x'));
    }

    protected function styled(string $type, array $format): TextColumn
    {
        $column = ColumnStyler::apply(TextColumn::make('value'), ['name' => 'value', 'type' => $type], $format);

        $this->assertInstanceOf(TextColumn::class, $column);

        return $column;
    }
}
