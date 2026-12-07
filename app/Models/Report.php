<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $user_id
 * @property string $name
 * @property string|null $description
 * @property string $data_source
 * @property string $visualization
 * @property string $metric
 * @property string|null $group_by
 * @property string $date_range
 * @property array<int, array{field: string, operator: string, value: string}>|null $filters
 * @property bool $is_scheduled
 * @property string|null $schedule_frequency
 * @property string|null $recipients
 * @property Carbon|null $last_run_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'user_id',
    'name',
    'description',
    'data_source',
    'visualization',
    'metric',
    'group_by',
    'date_range',
    'filters',
    'is_scheduled',
    'schedule_frequency',
    'recipients',
    'last_run_at',
])]
class Report extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'is_scheduled' => 'boolean',
            'last_run_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<ReportRun, $this>
     */
    public function runs(): HasMany
    {
        return $this->hasMany(ReportRun::class);
    }

    /**
     * @return HasOne<ReportRun, $this>
     */
    public function latestRun(): HasOne
    {
        return $this->hasOne(ReportRun::class)->latestOfMany();
    }
}
