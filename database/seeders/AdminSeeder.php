<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\UserPreference;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('cctv.admin.email');
        $password = config('cctv.admin.password');
        $name = config('cctv.admin.name', 'Command Center Admin');

        if (empty($email) || empty($password)) {
            throw new RuntimeException(
                'ADMIN_EMAIL dan ADMIN_PASSWORD wajib diisi di file .env sebelum menjalankan AdminSeeder.'
            );
        }

        $admin = User::updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => Hash::make($password),
                'email_verified_at' => now(),
            ]
        );

        UserPreference::firstOrCreate(
            ['user_id' => $admin->id],
            [
                'active_theme' => 'dark',
                'default_grid' => '4x4',
            ]
        );

        $zey = User::updateOrCreate(
            ['email' => 'zey@cctv-command.local'],
            [
                'name' => 'zey',
                'password' => Hash::make('zey123'),
                'email_verified_at' => now(),
            ]
        );

        UserPreference::firstOrCreate(
            ['user_id' => $zey->id],
            [
                'active_theme' => 'dark',
                'default_grid' => '4x4',
            ]
        );
    }
}
