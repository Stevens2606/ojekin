<?php

namespace App\Http\Controllers;

use App\Models\User;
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

        $request->session()->regenerate();

        return redirect()->intended(Auth::user()->homeRoute());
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
            'phone' => ['required', 'string', 'max:20'],
            'role' => ['required', Rule::in([User::ROLE_PASSENGER, User::ROLE_DRIVER])],
            'vehicle_plate' => ['nullable', 'required_if:role,driver', 'string', 'max:20'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], [
            'vehicle_plate.required_if' => 'Plat nomor wajib diisi untuk driver.',
        ]);

        if ($data['role'] !== User::ROLE_DRIVER) {
            $data['vehicle_plate'] = null;
        } else {
            $data['vehicle_plate'] = strtoupper($data['vehicle_plate']);
        }

        $user = User::create($data);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect($user->homeRoute())->with('success', 'Selamat datang di Ojekin, '.$user->name.'!');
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
