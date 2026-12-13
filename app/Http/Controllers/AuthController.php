<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function show(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email'    => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $admin = config('cpd.admin');

        if (
            strcasecmp($data['email'], $admin['email']) !== 0
            || ! hash_equals($admin['password'], $data['password'])
        ) {
            return back()->withErrors(['email' => 'These credentials do not match our records.'])->withInput();
        }

        $request->session()->regenerate();
        $request->session()->put('cpd_admin', $data['email']);

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->forget('cpd_admin');
        $request->session()->regenerateToken();

        return redirect()->route('verify.index');
    }
}
