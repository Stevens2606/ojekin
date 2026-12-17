<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Ride;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Riwayat & profil untuk aplikasi mobile. */
class AccountController extends Controller
{
    public function history(Request $request)
    {
        $user = $request->user();
        $relation = $user->isDriver() ? $user->ridesAsDriver() : $user->ridesAsPassenger();
        $completed = (clone $relation)->where('status', Ride::COMPLETED);

        $page = $relation->with('driver', 'passenger')->latest()->paginate(15);

        return response()->json([
            'summary' => [
                'total_trips' => (clone $completed)->count(),
                'total_money' => (int) (clone $completed)->sum($user->isDriver() ? \Illuminate\Support\Facades\DB::raw('CASE WHEN driver_earning > 0 THEN driver_earning ELSE price END') : 'price'),
                'total_km' => round((float) (clone $completed)->sum('distance_km'), 1),
                'rating' => $user->isDriver() ? $user->ratingSummary() : null,
            ],
            'rides' => collect($page->items())->map->toClientArray(),
            'next_page' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
        ]);
    }

    /** Profil sendiri: data akun + statistik publik. */
    public function profile(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'user' => AuthController::userArray($user),
            'profile' => $user->publicProfile(),
        ]);
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^[0-9+\-\s]{8,20}$/'],
            'vehicle_plate' => [Rule::requiredIf($user->isDriver()), 'nullable', 'string', 'max:20'],
        ], [
            'phone.regex' => 'No. HP hanya boleh angka, spasi, + atau - (8–20 karakter).',
            'vehicle_plate.required' => 'Plat nomor wajib diisi untuk driver.',
        ], ['name' => 'nama', 'phone' => 'no. HP', 'vehicle_plate' => 'plat nomor']);

        $user->update([
            'name' => trim($data['name']),
            'phone' => trim($data['phone']),
            'vehicle_plate' => $user->isDriver() ? strtoupper(trim($data['vehicle_plate'])) : null,
        ]);

        return response()->json(['user' => AuthController::userArray($user->fresh())]);
    }

    public function updatePassword(Request $request)
    {
        $request->validate([
            'current_password' => ['required', 'current_password:api'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], [
            'current_password.current_password' => 'Password lama salah.',
        ], ['current_password' => 'password lama', 'password' => 'password baru']);

        $user = $request->user();
        $user->update(['password' => $request->input('password')]);

        // Keluarkan perangkat lain, perangkat ini tetap login.
        $current = \App\Models\ApiToken::current($request);
        $user->apiTokens()->when($current, fn ($q) => $q->whereKeyNot($current->id))->delete();

        return response()->json(['message' => 'Password berhasil diganti.']);
    }
}
