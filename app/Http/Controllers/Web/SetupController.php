<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

/**
 * First run only: while there are no users, the owner creates their own login here.
 * After that this page is gone (404), so nobody else can use it.
 */
class SetupController extends Controller
{
    public function show()
    {
        abort_if(User::exists(), 404);

        return view('setup');
    }

    public function store(Request $request)
    {
        abort_if(User::exists(), 404);
        $data = $request->validate([
            'name' => 'required|string|max:80',
            'email' => 'required|email',
            'password' => ['required', 'confirmed', Password::min(10)],
        ]);
        User::create($data + ['is_owner' => true, 'email' => strtolower($data['email'])]);

        return view('setup', ['done' => true]);
    }
}
