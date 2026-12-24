<?php

namespace App\Modules\Access\Services;

use App\Models\User;

class UsernameRule
{
    /** Returns an error message, or null when the (lowercase) username is valid and free. */
    public static function error(string $username, ?int $exceptUserId = null): ?string
    {
        if (! preg_match('/^[a-z0-9._-]{3,30}$/', $username)) {
            return 'Username must be 3-30 characters: lowercase letters, digits, dot, underscore or dash.';
        }
        $taken = User::where('username', $username)->when($exceptUserId, fn ($q) => $q->where('id', '!=', $exceptUserId))->exists();

        return $taken ? 'This username is already taken.' : null;
    }
}
