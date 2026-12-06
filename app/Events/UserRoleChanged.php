<?php

namespace App\Events;

use App\Models\User;

class UserRoleChanged
{
    public function __construct(
        public readonly User $user,
        public readonly string $oldRole,
    ) {}
}
