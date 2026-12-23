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
        // User::factory(10)->create();

        // Local development accounts (password: "password").
        // Safe to run more than once: existing accounts are left alone.
        if (! User::where('email', 'admin@pogotrade.test')->exists()) {
            User::factory()->admin()->create([
                'name' => 'Platform Admin',
                'email' => 'admin@pogotrade.test',
            ]);
        }

        if (! User::where('email', 'test@example.com')->exists()) {
            User::factory()->create([
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);
        }
    }
}
