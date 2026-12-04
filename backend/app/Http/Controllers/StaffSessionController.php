<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class StaffSessionController extends Controller
{
    public function store(Request $request): Response
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:1024'],
        ]);

        $allowed = fn (User $user) => app()->environment('local') || ! in_array(strtolower($user->email), User::DEMO_EMAILS, true);
        if (! Auth::guard('web')->attemptWhen($credentials, $allowed)) {
            throw ValidationException::withMessages(['email' => 'Check your email and password.']);
        }

        $request->session()->regenerate();

        return response()->noContent();
    }

    public function destroy(Request $request): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
