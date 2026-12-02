<?php

namespace App\Modules\Access\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AccountService
{
    public function __construct(private AccessService $access = new AccessService()) {}

    public function recordAttempt(string $email, bool $ok, ?User $user, ?Request $request): void
    {
        DB::table('login_attempts')->insert([
            'email' => mb_strtolower($email),
            'user_id' => $user?->id,
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 255) : null,
            'successful' => $ok,
            'created_at' => now(),
        ]);
    }

    /** Deactivate without deleting, and end every session of the user at once. */
    public function deactivate(User $target, ?User $actor = null): void
    {
        DB::transaction(function () use ($target, $actor) {
            $target->forceFill(['is_active' => false])->save();
            DB::table('sessions')->where('user_id', $target->id)->delete();
            $this->access->audit($actor, null, 'user.deactivated', 'User', (string) $target->id);
        });
    }

    public function reactivate(User $target, ?User $actor = null): void
    {
        $target->forceFill(['is_active' => true])->save();
        $this->access->audit($actor, null, 'user.reactivated', 'User', (string) $target->id);
    }

    public function terminateSessions(User $target, ?string $exceptSessionId = null): int
    {
        $q = DB::table('sessions')->where('user_id', $target->id);
        if ($exceptSessionId) {
            $q->where('id', '!=', $exceptSessionId);
        }

        return $q->delete();
    }
}
