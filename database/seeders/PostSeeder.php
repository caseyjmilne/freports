<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Post;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;

/**
 * Demo posts spread across categories and the last six months, for testing summary reports and charts.
 */
class PostSeeder extends Seeder
{
    protected const CATEGORIES = ['Tutorials', 'News', 'Releases', 'Uncategorized'];

    protected const POST_COUNT = 40;

    public function run(): void
    {
        $categoryIds = [];

        foreach (self::CATEGORIES as $name) {
            $category = Category::query()->where('name', $name)->first();

            if ($category === null) {
                $category = Category::query()->create(['name' => $name]);
            }

            $categoryIds[] = $category->id;
        }

        // Fixed seed: the same posts and dates on every fresh run
        mt_srand(42);

        for ($i = 1; $i <= self::POST_COUNT; $i++) {
            $slug = 'demo-post-'.$i;

            if (Post::query()->where('slug', $slug)->exists()) {
                continue;
            }

            Post::query()->create([
                'title' => 'Demo post '.$i,
                'slug' => $slug,
                'body' => 'Demo content for report testing.',
                // Roughly one in ten posts is an unpublished draft
                'published_at' => mt_rand(1, 10) === 1 ? null : $this->randomDate(),
                'category_id' => $categoryIds[mt_rand(0, count($categoryIds) - 1)],
            ]);
        }

        mt_srand();
    }

    protected function randomDate(): CarbonInterface
    {
        return now()
            ->startOfMonth()
            ->subMonths(mt_rand(0, 5))
            ->addDays(mt_rand(0, 27))
            ->setTime(mt_rand(8, 18), mt_rand(0, 59));
    }
}
