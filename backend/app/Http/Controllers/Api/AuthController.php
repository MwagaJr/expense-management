<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/** Cookie sessions (Sanctum SPA mode): no token is ever visible to JavaScript. */
class AuthController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function login(Request $request): UserResource
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);

        if (! Auth::guard('web')->attempt([...$credentials, 'is_active' => true])) {
            $known = User::where('email', $credentials['email'])->first();
            $this->audit->log('auth.login_failed', $known, user: $known);
            throw ValidationException::withMessages(['email' => 'These credentials do not match our records.']);
        }

        $request->session()->regenerate();
        $user = Auth::guard('web')->user();
        $this->audit->log('auth.login', $user, user: $user);

        return new UserResource($user->load(UserResource::WITH));
    }

    public function logout(Request $request): Response
    {
        $this->audit->log('auth.logout', $request->user());
        Auth::guard('web')->logout();
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user()->load(UserResource::WITH));
    }
}
