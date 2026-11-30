<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        $key = 'login:'.strtolower($data['email']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Too many attempts. Try again in a minute.']);
        }

        $user = User::where('email', strtolower($data['email']))->first();
        if (! $user || ! $user->is_active || ! Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['email' => 'Email or password is wrong.']);
        }
        RateLimiter::clear($key);

        return ['token' => $user->createToken('staff', ['*'], now()->addDays(14))->plainTextToken] + $this->profile($user);
    }

    public function me(Request $request)
    {
        return $this->profile($request->user());
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    /** The user and every property they can open, with their role there: drives the property switcher. */
    private function profile(User $user): array
    {
        $props = Property::whereIn('id', $user->propertyIds())->orderBy('name')->get(['id', 'name', 'slug'])
            ->map(fn ($p) => $p->only(['id', 'name', 'slug']) + ['role' => $user->roleAt($p->id)]);

        return ['user' => $user->only(['id', 'name', 'email', 'is_owner']), 'properties' => $props];
    }
}
