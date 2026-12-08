<?php

use App\Plugins\Freports\Models\Report;
use App\Plugins\Freports\Query\ReportQueryBuilder;
use App\Plugins\Freports\Sources\SourceDiscovery;
use Filament\Facades\Filament;

$report = Report::latest('updated_at')->first();
$source = app(SourceDiscovery::class)->discover(Filament::getPanel('admin'))[$report->source];
$definition = $report->definition;

dump($report->name, $definition);

// The main report query
$query = app(ReportQueryBuilder::class)->build($source, $definition);
dump($query->toRawSql());
dump($query->get()->map->getAttributes()->all());

// The group count query (same as ViewReport::groupCounts)
if ($groupBy = $definition['group_by'] ?? null) {
    $column = ReportQueryBuilder::columnFor($source, $groupBy);

    $countQuery = app(ReportQueryBuilder::class)
        ->build($source, $definition)
        ->reorder()
        ->toBase()
        ->select($column.' as group_key')
        ->selectRaw('count(*) as aggregate')
        ->groupBy($column);

    dump($countQuery->toRawSql());
    dump($countQuery->pluck('aggregate', 'group_key')->all());
}