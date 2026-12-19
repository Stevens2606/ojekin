<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    /** Halaman "Profil saya". */
    public function show(Request $request)
    {
        $user = $request->user();

        return view('profile.show', [
            'user' => $user,
            'profile' => $user->publicProfile(),
            'totalMoney' => $user->totalMoney(),
        ]);
    }

    /** Ubah nama, no. HP, plat (driver). */
    public function update(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => Phone::RULES,
            'vehicle_plate' => [Rule::requiredIf($user->isDriver()), 'nullable', 'string', 'max:20'],
        ], [
            ...Phone::MESSAGES,
            'vehicle_plate.required' => 'Plat nomor wajib diisi untuk driver.',
        ], ['name' => 'nama', 'phone' => 'no. HP', 'vehicle_plate' => 'plat nomor']);

        $user->update([
            'name' => trim($data['name']),
            'phone' => trim($data['phone']),
            'vehicle_plate' => $user->isDriver() ? strtoupper(trim($data['vehicle_plate'])) : null,
        ]);

        return redirect()->route('profile')->with('success', 'Profil berhasil disimpan.');
    }

    /** Ganti password (wajib isi password lama). */
    public function updatePassword(Request $request)
    {
        $request->validateWithBag('password', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], [
            'current_password.current_password' => 'Password lama salah.',
        ], ['current_password' => 'password lama', 'password' => 'password baru']);

        $user = $request->user();
        $user->update(['password' => $request->input('password')]);
        $user->apiTokens()->delete(); // aplikasi di HP harus masuk lagi dengan password baru

        return redirect()->route('profile')->with('success', 'Password berhasil diganti. Aplikasi di HP perlu masuk lagi.');
    }

    /**
     * Profil pengguna lain (JSON untuk jendela profil).
     * Hanya boleh dilihat oleh orang yang pernah satu perjalanan dengannya.
     */
    public function public(Request $request, User $user)
    {
        abort_unless($request->user()->sharesRideWith($user), 404);

        return response()->json(['profile' => $user->publicProfile()]);
    }
}
