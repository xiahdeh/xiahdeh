<?php

namespace Modules\Accounts\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Accounts\Domain\Enums\MemberStatus;
use Modules\Accounts\Domain\Enums\UserRole;
use Modules\Accounts\Domain\Models\User;

/** Creates an account from the command line (the first administrator of a fresh server; there is no public registration). */
class CreateUser extends Command
{
    protected $signature = 'xiahdeh:user:create {email : Sign-in e-mail} {name : Display name} {--admin : Make the account an administrator}';

    protected $description = 'Create a user with a generated password, shown once (change it at first sign-in)';

    public function handle(): int
    {
        try {
            $data = validator(
                ['email' => mb_strtolower((string) $this->argument('email')), 'name' => trim((string) $this->argument('name'))],
                ['email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')], 'name' => ['required', 'string', 'max:160']],
            )->validate();
        } catch (ValidationException $e) {
            $this->components->error(implode(' ', $e->validator->errors()->all()));

            return self::FAILURE;
        }

        $password = Str::password(20, symbols: false);
        $user = new User(['name' => $data['name'], 'email' => $data['email'], 'password' => $password]);
        $user->forceFill([
            'role' => $this->option('admin') ? UserRole::Admin : UserRole::Member,
            'status' => MemberStatus::Active,
        ])->save();

        $this->line($password);
        $this->components->info("Account created ({$user->role->value}). The password above is shown only once.");

        return self::SUCCESS;
    }
}
