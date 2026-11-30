<?php

namespace App\Console\Commands;

use App\Actions\Fortify\CreateNewUser;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Creates the dashboard's single login. There is no sign-up page, so this is the only way in.
 */
class CreateUser extends Command
{
    protected $signature = 'app:create-user';

    protected $description = 'Create the dashboard login (only one user is allowed)';

    public function handle(CreateNewUser $creator): int
    {
        if (User::query()->exists()) {
            $this->error('A user already exists; the dashboard has only one login.');

            return self::FAILURE;
        }

        $input = [
            'name' => text('Name', required: true),
            'email' => text('Email', required: true),
            'password' => password('Password', required: true),
            'password_confirmation' => password('Password again', required: true),
        ];

        try {
            $user = $creator->create($input);
        } catch (ValidationException $exception) {
            foreach ($exception->validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        // The address is the owner's own; no verification mail is needed.
        $user->markEmailAsVerified();
        $this->info("Created the login {$user->email}.");

        return self::SUCCESS;
    }
}
