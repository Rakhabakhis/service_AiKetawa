<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->firstOrCreate(
            ['email' => 'admin@aiketawa.local'],
            [
                'name' => 'Admin AI Ketawa',
                'password' => Hash::make('AdminKetawa#2026!'),
                'email_verified_at' => now(),
            ],
        );

        $this->call([
            CategorySeeder::class,
            SiteSettingSeeder::class,
        ]);
    }
}
