<?php

use App\Actions\Fortify\CreateNewUser;
use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('factory:create-user {email} {name} {--manager} {--password-stdin}', function (CreateNewUser $accounts): int {
    if ($this->option('password-stdin')) {
        $password = rtrim((string) fgets(STDIN), "\r\n");
        $confirmation = $password;
    } elseif ($this->input->isInteractive()) {
        $password = (string) $this->secret('Password');
        $confirmation = (string) $this->secret('Confirm password');
    } else {
        $this->error('Use an interactive terminal or supply the password on standard input with --password-stdin.');

        return 1;
    }

    try {
        $account = $accounts->provision([
            'email' => $this->argument('email'),
            'name' => $this->argument('name'),
            'password' => $password,
            'password_confirmation' => $confirmation,
        ], manager: (bool) $this->option('manager'));
    } catch (ValidationException $exception) {
        $this->error($exception->validator->errors()->first());

        return 1;
    }

    $this->info("Factory {$account->factory_role} account created.");

    return 0;
})->purpose('Create a factory account with a password provided privately');

Artisan::command('factory:make-manager {email}', function (): int {
    $email = $this->argument('email');
    $user = is_string($email) ? User::query()->where('email', Str::lower(trim($email)))->first() : null;

    if ($user === null) {
        $this->error('No account was found for that email address.');

        return 1;
    }

    $user->factory_role = 'manager';
    $user->save();
    $this->info('The account now has manager access.');

    return 0;
})->purpose('Give an existing factory account manager access');
