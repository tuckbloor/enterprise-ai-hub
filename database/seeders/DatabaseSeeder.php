<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(FactoryDemoSeeder::class);

        if (app()->environment('local', 'testing')) {
            foreach (['manager' => 'Factory Manager', 'operator' => 'Factory Operator'] as $role => $name) {
                $email = "$role@alder-span.example";

                if (User::query()->where('email', $email)->doesntExist()) {
                    User::factory()->create([
                        'name' => $name,
                        'email' => $email,
                        'factory_role' => $role,
                    ]);
                }
            }
        }
    }
}
