<?php

namespace App\Plugins\Freports\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User;

class Report extends Model
{
    protected $table = 'freports_reports';

    protected $fillable = ['user_id', 'name', 'description', 'source', 'definition'];

    protected $casts = [
        'definition' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(config('auth.providers.users.model', User::class));
    }

    public function scopeOwnedBy(Builder $query, int $userId): void
    {
        $query->where('user_id', $userId);
    }
}