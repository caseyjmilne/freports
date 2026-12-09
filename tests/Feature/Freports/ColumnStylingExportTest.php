<?php

namespace Tests\Feature\Freports;

use App\Models\Post;
use App\Models\User;
use App\Plugins\Freports\Export\ReportExporter;
use App\Plugins\Freports\Models\Report;
use App\Plugins\Freports\Sources\SourceDiscovery;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ColumnStylingExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_styling_options_do_not_change_the_exported_text(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $title = 'A rather long post title that a limit of ten would cut';

        Post::query()->create(['title' => $title, 'slug' => 'long-title']);

        $report = Report::query()->create([
            'user_id' => $user->id,
            'name' => 'Posts',
            'source' => 'post',
            'definition' => [
                'type' => 'table',
                'columns' => [[
                    'field' => 'title',
                    'label' => null,
                    'format' => ['limit' => 10, 'prefix' => '#', 'badge' => true, 'color' => 'danger'],
                ]],
            ],
        ]);

        $source = app(SourceDiscovery::class)->discover(Filament::getPanel('admin'))['post'];
        $response = app(ReportExporter::class)->export($report, $source, 'csv');

        ob_start();
        $response->sendContent();
        $output = ltrim((string) ob_get_clean(), "\xEF\xBB\xBF");

        $lines = array_values(array_filter(explode("\n", $output), fn (string $line): bool => trim($line) !== ''));

        $this->assertSame([$title], str_getcsv(trim($lines[1]), escape: '\\'));
    }
}
