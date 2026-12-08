<?php

namespace Tests\Unit\Freports;

use App\Plugins\Freports\Charts\ChartData;
use PHPUnit\Framework\TestCase;

class ChartDataTest extends TestCase
{
    public function test_one_dimension_with_two_measures_gives_two_datasets(): void
    {
        $columns = [
            $this->dimension('d__category__name', 'Category → Name'),
            $this->measure('m__count', 'Count'),
            $this->measure('m__sum__price', 'Sum of Price'),
        ];

        $rows = [
            ['d__category__name' => 'News', 'm__count' => 3, 'm__sum__price' => '10.5'],
            ['d__category__name' => 'Tech', 'm__count' => 2, 'm__sum__price' => '4'],
        ];

        $chart = ChartData::make($columns, $rows, 'bar');

        $this->assertSame(['News', 'Tech'], $chart['labels']);
        $this->assertCount(2, $chart['datasets']);
        $this->assertSame(['label' => 'Count', 'data' => [3.0, 2.0]], $chart['datasets'][0]);
        $this->assertSame(['label' => 'Sum of Price', 'data' => [10.5, 4.0]], $chart['datasets'][1]);
        $this->assertFalse($chart['truncated']);
    }

    public function test_two_dimensions_give_one_dataset_per_second_dimension_value(): void
    {
        $columns = [
            $this->dimension('d__published_at__month', 'Published At (Month)'),
            $this->dimension('d__category__name', 'Category → Name'),
            $this->measure('m__count', 'Count'),
            $this->measure('m__sum__price', 'Sum of Price'),
        ];

        $rows = [
            ['d__published_at__month' => '2026-01', 'd__category__name' => 'News', 'm__count' => 1, 'm__sum__price' => 9],
            ['d__published_at__month' => '2026-01', 'd__category__name' => 'Tech', 'm__count' => 2, 'm__sum__price' => 9],
            ['d__published_at__month' => '2026-02', 'd__category__name' => 'News', 'm__count' => 4, 'm__sum__price' => 9],
        ];

        $chart = ChartData::make($columns, $rows, 'line');

        $this->assertSame(['2026-01', '2026-02'], $chart['labels']);
        $this->assertSame([
            ['label' => 'News', 'data' => [1.0, 4.0]],
            ['label' => 'Tech', 'data' => [2.0, 0.0]],
        ], $chart['datasets']);
    }

    public function test_pie_with_two_dimensions_sums_across_the_second_dimension(): void
    {
        $columns = [
            $this->dimension('d__category__name', 'Category → Name'),
            $this->dimension('d__status', 'Status'),
            $this->measure('m__count', 'Count'),
        ];

        $rows = [
            ['d__category__name' => 'News', 'd__status' => 'draft', 'm__count' => 1],
            ['d__category__name' => 'News', 'd__status' => 'published', 'm__count' => 5],
            ['d__category__name' => 'Tech', 'd__status' => 'draft', 'm__count' => 2],
        ];

        $chart = ChartData::make($columns, $rows, 'pie');

        $this->assertSame(['News', 'Tech'], $chart['labels']);
        $this->assertSame([['label' => 'Count', 'data' => [6.0, 2.0]]], $chart['datasets']);
    }

    public function test_null_dimension_value_is_labelled_empty(): void
    {
        $columns = [
            $this->dimension('d__category__name', 'Category → Name'),
            $this->measure('m__count', 'Count'),
        ];

        $rows = [
            ['d__category__name' => null, 'm__count' => 7],
            ['d__category__name' => 'News', 'm__count' => 3],
        ];

        $chart = ChartData::make($columns, $rows, 'bar');

        $this->assertSame([ChartData::EMPTY_LABEL, 'News'], $chart['labels']);
        $this->assertSame([7.0, 3.0], $chart['datasets'][0]['data']);
    }

    public function test_date_min_and_max_measures_are_skipped(): void
    {
        $columns = [
            $this->dimension('d__category__name', 'Category → Name'),
            $this->measure('m__min__published_at', 'Minimum of Published At', 'date'),
            $this->measure('m__count', 'Count'),
            $this->measure('m__max__published_at', 'Maximum of Published At', 'date'),
        ];

        $rows = [
            ['d__category__name' => 'News', 'm__min__published_at' => '2026-01-01', 'm__count' => 3, 'm__max__published_at' => '2026-02-01'],
        ];

        $chart = ChartData::make($columns, $rows, 'bar');

        $this->assertSame([['label' => 'Count', 'data' => [3.0]]], $chart['datasets']);

        $onlyDates = [$columns[0], $columns[1], $columns[3]];

        $this->assertSame([], ChartData::make($onlyDates, $rows, 'bar')['datasets']);
    }

    protected function dimension(string $key, string $label): array
    {
        return ['key' => $key, 'label' => $label, 'type' => 'text', 'kind' => 'dimension'];
    }

    protected function measure(string $key, string $label, string $type = 'number'): array
    {
        return ['key' => $key, 'label' => $label, 'type' => $type, 'kind' => 'measure'];
    }
}
