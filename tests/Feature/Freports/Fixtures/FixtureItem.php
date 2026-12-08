<?php

namespace Tests\Feature\Freports\Fixtures;

use App\Models\Category;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Test-only soft-delete model for resource-aware source tests.
 */
class FixtureItem extends Model
{
    use SoftDeletes;

    protected $table = 'fixture_items';

    protected $fillable = ['name', 'is_visible', 'category_id'];

    protected $casts = [
        'is_visible' => 'boolean',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
