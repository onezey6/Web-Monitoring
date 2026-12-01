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
                'role' => 'admin',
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

        $operatorName = config('cctv.operator.name');
        $operatorEmail = config('cctv.operator.email');
        $operatorPassword = config('cctv.operator.password');

        if (! empty($operatorName) && ! empty($operatorEmail) && ! empty($operatorPassword)) {
            $operator = User::updateOrCreate(
                ['email' => $operatorEmail],
                [
                    'name' => $operatorName,
                    'password' => Hash::make($operatorPassword),
                    'role' => 'admin',
                    'email_verified_at' => now(),
                ]
            );

            UserPreference::firstOrCreate(
                ['user_id' => $operator->id],
                [
                    'active_theme' => 'dark',
                    'default_grid' => '4x4',
                ]
            );
        }

        $viewerName = config('cctv.viewer.name');
        $viewerEmail = config('cctv.viewer.email');
        $viewerPassword = config('cctv.viewer.password');

        if (! empty($viewerName) && ! empty($viewerEmail) && ! empty($viewerPassword)) {
            $viewer = User::updateOrCreate(
                ['email' => $viewerEmail],
                [
                    'name' => $viewerName,
                    'password' => Hash::make($viewerPassword),
                    'role' => 'viewer',
                    'email_verified_at' => now(),
                ]
            );

            UserPreference::firstOrCreate(
                ['user_id' => $viewer->id],
                [
                    'active_theme' => 'dark',
                    'default_grid' => '4x4',
                ]
            );
        }
    }
}
