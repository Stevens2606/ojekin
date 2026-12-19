<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()->withErrors(['email' => 'Email atau password salah.'])->onlyInput('email');
        }

        $user = Auth::user();
        if ($user->isSuspended()) {
            Auth::logout();

            return back()->withErrors(['email' => 'Akunmu diblokir admin'.($user->status_reason ? ': '.$user->status_reason : '.')])->onlyInput('email');
        }

        $request->session()->regenerate();

        if ($user->isPending()) {
            return redirect($user->homeRoute())->with('success', 'Akun driver-mu masih menunggu verifikasi admin.');
        }

        return redirect()->intended($user->homeRoute());
    }

    public function showRegister()
    {
        return view('auth.register');
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'phone' => Phone::RULES,
            'role' => ['required', Rule::in([User::ROLE_PASSENGER, User::ROLE_DRIVER])],
            'vehicle_plate' => ['nullable', 'required_if:role,driver', 'string', 'max:20'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], [
            ...Phone::MESSAGES,
            'vehicle_plate.required_if' => 'Plat nomor wajib diisi untuk driver.',
        ]);

        if ($data['role'] !== User::ROLE_DRIVER) {
            $data['vehicle_plate'] = null;
            $data['status'] = User::STATUS_ACTIVE;
        } else {
            $data['vehicle_plate'] = strtoupper($data['vehicle_plate']);
            // Driver baru harus diverifikasi admin sebelum bisa menerima pesanan.
            $data['status'] = User::STATUS_PENDING;
        }

        $user = User::create($data);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect($user->homeRoute())->with('success', $user->isPending()
            ? 'Pendaftaran berhasil! Akun driver-mu sedang diverifikasi admin. Kamu bisa online setelah disetujui.'
            : 'Selamat datang di Ojekin, '.$user->name.'!');
    }

    public function logout(Request $request)
    {
        $user = $request->user();
        if ($user?->isDriver()) {
            $user->update(['is_online' => false]);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
