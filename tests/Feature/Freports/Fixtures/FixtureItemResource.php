<?php

namespace Tests\Feature\Freports\Fixtures;

use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/**
 * Test-only resource whose query a report must respect.
 */
class FixtureItemResource extends Resource
{
    protected static ?string $model = FixtureItem::class;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            // Like a resource with a trashed filter: trashed rows are let back in
            ->withoutGlobalScopes([SoftDeletingScope::class])
            // The condition reports must keep
            ->where('fixture_items.is_visible', true)
            // Shape that reports must remove
            ->with('category')
            ->select('fixture_items.*')
            ->selectRaw('? as fixture_extra', ['extra'])
            ->latest('id');
    }

    public static function getPages(): array
    {
        return [];
    }
}
