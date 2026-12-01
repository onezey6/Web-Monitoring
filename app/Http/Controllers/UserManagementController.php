<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\UserPreference;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UserManagementController extends Controller
{
    public function index(): JsonResponse
    {
        $users = User::query()
            ->orderByRaw("CASE WHEN role = 'admin' THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->get(['id', 'name', 'email', 'role', 'created_at'])
            ->map(fn (User $u): array => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->role ?? 'admin',
                'created_at' => $u->created_at?->format('d/m/Y H:i'),
            ]);

        return response()->json(['users' => $users]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['nullable', 'email', 'max:120', 'unique:users,email'],
            'password' => ['required', 'string', 'min:4', 'max:100'],
            'role' => ['required', 'in:admin,viewer'],
        ]);

        $name = trim($validated['name']);
        if (User::query()->whereRaw('LOWER(name) = ?', [Str::lower($name)])->exists()) {
            return response()->json([
                'message' => "Username '{$name}' sudah digunakan.",
            ], 422);
        }

        $email = ! empty($validated['email'])
            ? Str::lower(trim($validated['email']))
            : Str::slug($name, '.').'.'.Str::lower(Str::random(4)).'@cctv-command.local';

        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($validated['password']),
            'role' => $validated['role'],
            'email_verified_at' => now(),
        ]);

        UserPreference::firstOrCreate(
            ['user_id' => $user->id],
            ['active_theme' => 'dark', 'default_grid' => '4x4']
        );

        return response()->json([
            'message' => "Akun {$user->name} ({$user->role}) berhasil dibuat.",
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'created_at' => $user->created_at?->format('d/m/Y H:i'),
            ],
        ], 201);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        if ($request->user()->id === $user->id) {
            return response()->json([
                'message' => 'Tidak dapat menghapus akun yang sedang Anda gunakan.',
            ], 422);
        }

        $name = $user->name;
        $user->delete();

        return response()->json([
            'message' => "Akun {$name} berhasil dihapus.",
        ]);
    }
}
