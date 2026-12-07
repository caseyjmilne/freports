<?php

use App\Models\User;
use App\Plugins\Freports\Models\Report;
use App\Plugins\Freports\Query\ReportRunner;
use App\Plugins\Freports\Sources\SourceDiscovery;
use Filament\Facades\Filament;

$report = Report::create([
    'user_id' => User::first()->id,
    'name' => 'All posts',
    'source' => 'post',
    'definition' => [
        'columns' => ['id', 'title', 'published_at'],
        'sorts' => [['field' => 'published_at', 'direction' => 'desc']],
    ],
]);

$source = app(SourceDiscovery::class)->discover(Filament::getPanel('admin'))[$report->source];

$result = app(ReportRunner::class)->run($source, $report->fresh()->definition);

dump($result['rows']->items());