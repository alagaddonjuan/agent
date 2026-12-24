<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function showLogin()
    {
        if (auth()->check()) {
            return redirect()->route('app.overview');
        }

        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (auth()->attempt($credentials, $request->boolean('remember'))) {
            $request->session()->regenerate();
            $firstTenant = Tenant::orderByRaw("CASE WHEN status = 'live' THEN 0 ELSE 1 END")->first();
            if ($firstTenant) {
                $request->session()->put('valtora_active_tenant_id', $firstTenant->id);
            }

            return redirect()->intended(route('app.overview'));
        }

        return back()->withErrors([
            'email' => 'Invalid email or password. Try admin@q4iltd.com / Valtora@2026.',
        ])->onlyInput('email');
    }

    public function logout(Request $request)
    {
        auth()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('landing');
    }
}
