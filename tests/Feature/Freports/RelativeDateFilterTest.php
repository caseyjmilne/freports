<?php

namespace Tests\Feature\Freports;

use App\Models\Post;
use App\Plugins\Freports\Query\ReportQueryBuilder;
use App\Plugins\Freports\Sources\SourceDiscovery;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class RelativeDateFilterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-08 12:00:00');

        foreach (['2026-12-08 09:00:00', '2026-12-01 09:00:00', '2026-11-01 09:00:00'] as $publishedAt) {
            Post::query()->create([
                'title' => 'Post '.substr($publishedAt, 0, 10),
                'slug' => 'post-'.substr($publishedAt, 0, 10),
                'published_at' => $publishedAt,
            ]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_last_7_days_returns_only_posts_from_the_last_7_days(): void
    {
        $this->assertSame(['Post 2026-12-08'], $this->titlesFor('last_7_days'));
    }

    public function test_this_month_returns_posts_from_this_month(): void
    {
        $this->assertSame(['Post 2026-12-01', 'Post 2026-12-08'], $this->titlesFor('this_month'));
    }

    /**
     * @return list<string>
     */
    protected function titlesFor(string $period): array
    {
        $source = app(SourceDiscovery::class)->discover(Filament::getPanel('admin'))['post'];

        $definition = [
            'columns' => ['title'],
            'filters' => [['field' => 'published_at', 'operator' => 'in_period', 'value' => $period]],
        ];

        return app(ReportQueryBuilder::class)
            ->build($source, $definition)
            ->pluck('title')
            ->sort()
            ->values()
            ->all();
    }
}
