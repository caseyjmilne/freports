<?php

namespace Tests\Feature\Freports;

use App\Models\Post;
use App\Models\User;
use App\Plugins\Freports\Export\ReportExporter;
use App\Plugins\Freports\Models\Report;
use App\Plugins\Freports\Query\ReportQueryBuilder;
use App\Plugins\Freports\Sources\SourceDiscovery;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ColumnEditorTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->actingAs($this->user);

        Post::query()->create(['title' => 'First post', 'slug' => 'first-post']);
        Post::query()->create(['title' => 'Second post', 'slug' => 'second-post']);
    }

    public function test_report_in_the_old_shape_still_builds_and_returns_rows(): void
    {
        $report = $this->report(['type' => 'table', 'columns' => ['title', 'slug']]);

        $rows = app(ReportQueryBuilder::class)
            ->build($this->postSource(), $report->definition)
            ->get()
            ->map(fn (Post $post): array => $post->only(['title', 'slug']))
            ->sortBy('title')
            ->values()
            ->all();

        $this->assertSame([
            ['title' => 'First post', 'slug' => 'first-post'],
            ['title' => 'Second post', 'slug' => 'second-post'],
        ], $rows);
    }

    public function test_export_header_uses_the_custom_column_label(): void
    {
        $report = $this->report(['type' => 'table', 'columns' => [
            ['field' => 'title', 'label' => 'Post title'],
            ['field' => 'slug', 'label' => null],
        ]]);

        $response = app(ReportExporter::class)->export($report, $this->postSource(), 'csv');

        ob_start();
        $response->sendContent();
        $output = (string) ob_get_clean();

        $firstRow = strtok($output, "\n");

        // OpenSpout may add a BOM and quote cells, so check the cells rather than the exact line
        $this->assertSame(['Post title', 'Slug'], str_getcsv(ltrim($firstRow, "\xEF\xBB\xBF"), escape: '\\'));
    }

    protected function report(array $definition): Report
    {
        return Report::query()->create([
            'user_id' => $this->user->id,
            'name' => 'Posts',
            'source' => 'post',
            'definition' => $definition,
        ]);
    }

    protected function postSource(): array
    {
        return app(SourceDiscovery::class)->discover(Filament::getPanel('admin'))['post'];
    }
}
