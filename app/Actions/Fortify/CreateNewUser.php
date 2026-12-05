<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, mixed>  $input
     */
    public function create(array $input): User
    {
        abort_unless(config()->boolean('fortify.public_registration'), 404);

        try {
            return $this->provision($input, firstSignup: true);
        } catch (LockTimeoutException) {
            abort(503, 'Account creation is busy. Please try again.');
        }
    }

    /** @param array<string, mixed> $input */
    public function provision(array $input, bool $manager = false, bool $firstSignup = false): User
    {
        if (is_string($input['email'] ?? null)) {
            $input['email'] = Str::lower(trim($input['email']));
        }

        $validated = Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ])->validate();

        $user = new User([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
        ]);

        $store = Cache::store('database')->getStore();
        if (! $store instanceof LockProvider) {
            throw new LockTimeoutException('Shared account provisioning lock is unavailable.');
        }

        return $store->lock('factory-account-provisioning', 30)->block(5, function () use ($user, $manager, $firstSignup): User {
            $user->factory_role = $manager || ($firstSignup && User::query()->doesntExist()) ? 'manager' : 'operator';
            $user->save();

            return $user;
        });
    }
}
