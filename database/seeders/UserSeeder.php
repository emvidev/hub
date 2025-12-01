<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $user = User::where('email', 'admin@emvi.dev')->first();

        if (! $user) {
            User::create([
                'id' => (string) Str::ulid(),
                'name' => 'Admin User',
                'email' => 'admin@emvi.dev',
                'password' => bcrypt('password'),
                'role' => 'owner',
                'email_verified_at' => now(),
            ]);
        }
    }
}
