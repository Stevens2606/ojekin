<?php

namespace App\Http\Controllers;

use App\Services\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;

/** Lupa password (web & API memakai aturan yang sama). */
class PasswordResetController extends Controller
{
    public function showForgot()
    {
        return view('auth.forgot-password');
    }

    public function send(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:150']]);
        PasswordReset::sendLink($data['email']);

        return $request->expectsJson() || $request->is('api/*')
            ? response()->json(['message' => PasswordReset::SENT])
            : back()->with('success', PasswordReset::SENT);
    }

    public function showReset(Request $request, string $token)
    {
        return view('auth.reset-password', ['token' => $token, 'email' => $request->string('email')->toString()]);
    }

    public function reset(Request $request)
    {
        PasswordReset::reset($request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)],
        ], [], ['password' => 'password baru']));

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['message' => PasswordReset::DONE]);
        }

        Auth::guard('web')->logout();
        $request->session()->regenerate();

        return redirect()->route('login')->with('success', PasswordReset::DONE);
    }
}
