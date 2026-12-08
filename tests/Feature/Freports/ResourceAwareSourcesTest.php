<?php

namespace Tests\Feature\Freports;

use App\Models\Category;
use App\Models\User;
use App\Plugins\Freports\Query\ReportQueryBuilder;
use App\Plugins\Freports\Query\SummaryBuilder;
use App\Plugins\Freports\Sources\SourceDiscovery;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\Feature\Freports\Fixtures\DenyAllPolicy;
use Tests\Feature\Freports\Fixtures\FixtureItem;
use Tests\Feature\Freports\Fixtures\FixtureItemResource;
use Tests\TestCase;

class ResourceAwareSourcesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        (require __DIR__.'/Fixtures/create_fixture_items_table.php')->up();

        // Test-only resource, added to the admin panel for this test's application instance only
        Filament::getPanel('admin')->resources([FixtureItemResource::class]);

        $this->actingAs(User::factory()->create());

        $alpha = Category::query()->create(['name' => 'Alpha']);
        $beta = Category::query()->create(['name' => 'Beta']);

        FixtureItem::query()->create(['name' => 'Alpha one', 'category_id' => $alpha->id]);
        FixtureItem::query()->create(['name' => 'Alpha two', 'category_id' => $alpha->id]);
        FixtureItem::query()->create(['name' => 'Beta one', 'category_id' => $beta->id]);
        FixtureItem::query()->create(['name' => 'Hidden', 'is_visible' => false, 'category_id' => $alpha->id]);
        FixtureItem::query()->create(['name' => 'Trashed', 'category_id' => $alpha->id])->delete();
    }

    public function test_sources_the_user_cannot_view_are_not_offered(): void
    {
        Gate::policy(Category::class, DenyAllPolicy::class);

        $sources = $this->sources();

        $this->assertArrayNotHasKey('category', $sources);
        $this->assertArrayHasKey('post', $sources);
    }

    public function test_related_fields_are_hidden_when_the_user_cannot_view_the_related_resource(): void
    {
        $this->assertArrayHasKey('category.name', $this->sources()['post']['fields']);

        Gate::policy(Category::class, DenyAllPolicy::class);

        $fields = $this->sources()['post']['fields'];

        $this->assertArrayNotHasKey('category.name', $fields);
        $this->assertArrayHasKey('title', $fields);
    }

    public function test_report_query_respects_the_resource_query(): void
    {
        $names = app(ReportQueryBuilder::class)
            ->build($this->sources()['fixture-item'], ['columns' => ['name']])
            ->pluck('name')
            ->sort()
            ->values()
            ->all();

        $this->assertSame(['Alpha one', 'Alpha two', 'Beta one'], $names);
    }

    public function test_summary_ignores_resource_selects_and_eager_loads(): void
    {
        $source = $this->sources()['fixture-item'];

        $this->assertSame([], app(ReportQueryBuilder::class)->newQuery($source)->getEagerLoads());

        $results = app(SummaryBuilder::class)->results($source, [
            'dimensions' => [['field' => 'category.name', 'period' => null]],
            'measures' => [['function' => 'count', 'field' => null]],
        ]);

        $this->assertEquals([
            ['d__category__name' => 'Alpha', 'm__count' => 2],
            ['d__category__name' => 'Beta', 'm__count' => 1],
        ], $results['rows']);
        $this->assertEquals(['m__count' => 3], $results['total']);
    }

    public function test_trashed_rows_are_excluded_even_when_the_resource_includes_them(): void
    {
        // The resource itself lets trashed rows through
        $this->assertContains('Trashed', FixtureItemResource::getEloquentQuery()->pluck('name')->all());

        $names = app(ReportQueryBuilder::class)
            ->build($this->sources()['fixture-item'], ['columns' => ['name']])
            ->pluck('name')
            ->all();

        $this->assertNotContains('Trashed', $names);
    }

    protected function sources(): array
    {
        return app(SourceDiscovery::class)->discover(Filament::getPanel('admin'));
    }
}
