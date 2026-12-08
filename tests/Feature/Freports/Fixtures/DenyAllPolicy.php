<?php

namespace Tests\Feature\Freports\Fixtures;

use App\Models\User;

class DenyAllPolicy
{
    public function viewAny(User $user): bool
    {
        return false;
    }
}
