<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/** Login / daftar / logout untuk aplikasi mobile (token Bearer). */
class AuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = User::where('email', $data['email'])->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'Email atau password salah.']);
        }
        if ($user->isAdmin()) {
            throw ValidationException::withMessages(['email' => 'Akun admin hanya bisa dipakai di versi web.']);
        }
        if ($user->isSuspended()) {
            throw ValidationException::withMessages(['email' => 'Akunmu diblokir admin'.($user->status_reason ? ': '.$user->status_reason : '.')]);
        }

        return $this->tokenResponse($user, $data['device_name'] ?? 'Aplikasi Ojekin');
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^[0-9+\-\s]{8,20}$/'],
            'role' => ['required', Rule::in([User::ROLE_PASSENGER, User::ROLE_DRIVER])],
            'vehicle_plate' => ['nullable', 'required_if:role,driver', 'string', 'max:20'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'device_name' => ['nullable', 'string', 'max:100'],
        ], [
            'vehicle_plate.required_if' => 'Plat nomor wajib diisi untuk driver.',
            'phone.regex' => 'No. HP hanya boleh angka, spasi, + atau - (8–20 karakter).',
        ], ['name' => 'nama', 'phone' => 'no. HP', 'vehicle_plate' => 'plat nomor']);

        $user = User::create([
            'name' => trim($data['name']),
            'email' => $data['email'],
            'phone' => trim($data['phone']),
            'role' => $data['role'],
            'status' => $data['role'] === User::ROLE_DRIVER ? User::STATUS_PENDING : User::STATUS_ACTIVE,
            'vehicle_plate' => $data['role'] === User::ROLE_DRIVER ? strtoupper(trim($data['vehicle_plate'])) : null,
            'password' => $data['password'],
        ]);

        return $this->tokenResponse($user, $data['device_name'] ?? 'Aplikasi Ojekin', 201);
    }

    /** Keluar: hapus token perangkat ini saja. */
    public function logout(Request $request)
    {
        $user = $request->user();
        if ($user->isDriver()) {
            $user->update(['is_online' => false]);
        }
        ApiToken::current($request)?->delete();

        return response()->json(['message' => 'Berhasil keluar.']);
    }

    public function me(Request $request)
    {
        return response()->json(['user' => self::userArray($request->user()->fresh())]);
    }

    /** Data akun sendiri (termasuk email & status online). */
    public static function userArray(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'initials' => $user->initials(),
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->role,
            'status' => $user->status ?? User::STATUS_ACTIVE,
            'status_label' => $user->statusLabel(),
            'vehicle_plate' => $user->vehicle_plate,
            'is_online' => (bool) $user->is_online,
            'lat' => $user->lat,
            'lng' => $user->lng,
            'rating' => $user->isDriver() ? $user->ratingSummary() : null,
            'balance' => (int) $user->balance,
        ];
    }

    private function tokenResponse(User $user, string $device, int $status = 200)
    {
        return response()->json([
            'token' => ApiToken::issue($user, $device),
            'user' => self::userArray($user),
        ], $status);
    }
}
