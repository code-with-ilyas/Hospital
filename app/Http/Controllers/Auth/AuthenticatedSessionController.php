<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\LoginHistory;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $user = $request->user();

        if (! $user->is_active) {
            Auth::guard('web')->logout();
            LoginHistory::create([
                'user_id' => $user->id,
                'email' => $user->email,
                'successful' => false,
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 255),
            ]);

            return back()->withErrors(['email' => 'Your account is inactive. Please contact the hospital administrator.'])->onlyInput('email');
        }

        $request->session()->regenerate();

        $user->forceFill(['last_login_at' => now()])->save();
        LoginHistory::create([
            'user_id' => $user->id,
            'email' => $user->email,
            'successful' => true,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
        ]);
        AuditLogger::log('auth.login', $user, "User '{$user->name}' signed in");

        $target = $user->hasRole('Patient') ? route('portal', absolute: false) : route('dashboard', absolute: false);

        return redirect()->intended($target);
    }

    public function destroy(Request $request): RedirectResponse
    {
        AuditLogger::log('auth.logout', $request->user(), 'User signed out');

        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
