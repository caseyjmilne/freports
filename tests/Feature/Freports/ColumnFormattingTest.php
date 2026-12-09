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

class ColumnFormattingTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->actingAs($this->user);

        // Posts' only number field is the id, so give the post a known one
        Post::unguarded(fn (): Post => Post::query()->create([
            'id' => 12345,
            'title' => 'Big post',
            'slug' => 'big-post',
            'published_at' => '2026-12-08 14:05:09',
        ]));
    }

    public function test_export_applies_divide_by_and_keeps_the_number_without_prefix(): void
    {
        $rows = $this->exportRows([
            'type' => 'table',
            'columns' => [
                ['field' => 'title', 'label' => null],
                ['field' => 'id', 'label' => 'Amount', 'format' => ['decimals' => 2, 'divide_by' => 100, 'prefix' => '$']],
            ],
        ], $output);

        $this->assertSame(['Title', 'Amount'], $rows[0]);
        $this->assertSame(['Big post', '123.45'], $rows[1]);
        $this->assertStringNotContainsString('$', $output);
    }

    public function test_report_saved_without_format_exports_as_before(): void
    {
        $rows = $this->exportRows(['type' => 'table', 'columns' => ['title', 'published_at', 'id']]);

        $this->assertSame(['Title', 'Published At', 'Id'], $rows[0]);
        $this->assertSame(['Big post', '2026-12-08 14:05:09', '12345'], $rows[1]);
    }

    /**
     * @return list<list<string>>
     */
    protected function exportRows(array $definition, ?string &$output = null): array
    {
        $report = Report::query()->create([
            'user_id' => $this->user->id,
            'name' => 'Posts',
            'source' => 'post',
            'definition' => $definition,
        ]);

        $source = app(SourceDiscovery::class)->discover(Filament::getPanel('admin'))['post'];
        $response = app(ReportExporter::class)->export($report, $source, 'csv');

        ob_start();
        $response->sendContent();
        $output = ltrim((string) ob_get_clean(), "\xEF\xBB\xBF");

        $lines = array_values(array_filter(explode("\n", $output), fn (string $line): bool => trim($line) !== ''));

        return array_map(fn (string $line): array => str_getcsv(trim($line), escape: '\\'), $lines);
    }
}
