<?php

namespace Tests\Unit\Freports;

use App\Plugins\Freports\Support\ReportDefinition;
use PHPUnit\Framework\TestCase;

class ReportDefinitionTest extends TestCase
{
    public function test_old_string_shape_is_normalized_with_null_labels(): void
    {
        $definition = ['columns' => ['title', 'category.name']];

        $this->assertSame([
            ['field' => 'title', 'label' => null, 'format' => []],
            ['field' => 'category.name', 'label' => null, 'format' => []],
        ], ReportDefinition::columns($definition));
        $this->assertSame(['title', 'category.name'], ReportDefinition::columnFields($definition));
    }

    public function test_new_shape_passes_through_unchanged(): void
    {
        $columns = [
            ['field' => 'title', 'label' => 'Post title', 'format' => []],
            ['field' => 'price', 'label' => null, 'format' => ['decimals' => 2, 'prefix' => '$']],
        ];

        $this->assertSame($columns, ReportDefinition::columns(['columns' => $columns]));
    }

    public function test_a_mix_of_both_shapes_is_normalized(): void
    {
        $definition = ['columns' => [
            'title',
            ['field' => 'category.name', 'label' => 'Category'],
            ['field' => 'published_at'],
        ]];

        $this->assertSame([
            ['field' => 'title', 'label' => null, 'format' => []],
            ['field' => 'category.name', 'label' => 'Category', 'format' => []],
            ['field' => 'published_at', 'label' => null, 'format' => []],
        ], ReportDefinition::columns($definition));
    }

    public function test_column_label_uses_the_custom_label_or_the_field_label(): void
    {
        $source = ['fields' => ['title' => ['label' => 'Title']]];

        $this->assertSame('Post title', ReportDefinition::columnLabel(['field' => 'title', 'label' => 'Post title'], $source));
        $this->assertSame('Title', ReportDefinition::columnLabel(['field' => 'title', 'label' => null], $source));
    }
}
