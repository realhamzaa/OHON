<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Access\Services\UsernameRule;
use Illuminate\Console\Command;

class SetUsername extends Command
{
    protected $signature = 'ohon:set-username {email} {username}';

    protected $description = 'Set the login username of an existing user.';

    public function handle(): int
    {
        $user = User::where('email', mb_strtolower($this->argument('email')))->first();
        if (! $user) {
            $this->error('No user with this email.');

            return self::FAILURE;
        }
        $username = mb_strtolower(trim($this->argument('username')));
        if ($err = UsernameRule::error($username, $user->id)) {
            $this->error($err);

            return self::FAILURE;
        }
        $user->forceFill(['username' => $username])->save();
        $this->info("Username set. You can now log in with {$username} or the email.");

        return self::SUCCESS;
    }
}
