<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Browser login for the staff screens (session cookie). The mobile/API login stays in Api\AuthController. */
class AuthController extends Controller
{
    public function show()
    {
        return Auth::check() ? redirect()->route('staff.home') : view('staff.login');
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        $ok = Auth::attempt(['email' => strtolower($data['email']), 'password' => $data['password'], 'is_active' => true], $request->boolean('remember'));
        if (! $ok) {
            return back()->withErrors(['email' => 'Wrong email or password.'])->onlyInput('email');
        }
        $request->session()->regenerate();
        AuditLog::record('auth.login', $request->user());

        return redirect()->intended(route('staff.home'));
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
