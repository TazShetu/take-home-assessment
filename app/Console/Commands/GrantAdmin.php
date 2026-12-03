<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * The only way to make someone an admin. Registration is open and emails are
 * not verified, so admin rights never come from anything a visitor can type.
 */
#[Signature('app:grant-admin {email : The email address of a registered user}')]
#[Description('Let a registered user open the admin usage report')]
class GrantAdmin extends Command
{
    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));

        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

        if ($user === null) {
            $this->error("No user is registered with the email {$email}.");

            return self::FAILURE;
        }

        if ($user->is_admin) {
            $this->info("{$user->email} is already an admin.");

            return self::SUCCESS;
        }

        $user->is_admin = true;
        $user->save();

        $this->info("{$user->email} is now an admin and can open the usage report.");

        return self::SUCCESS;
    }
}
