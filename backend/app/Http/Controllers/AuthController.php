<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AccountSessionService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController
{
    public function register(RegisterRequest $request): JsonResponse
    {
        $user = User::create($request->validated());
        $user->refresh();

        return response()->json(['message' => 'Account created. Please log in.', 'data' => new UserResource($user)], 201);
    }

    private function authenticatedUser(LoginRequest $request): User
    {
        $user = User::where('email', $request->validated('email'))->first();
        // Use a fixed hash for unknown users so failed logins still perform password hashing work.
        $hash = $user?->password ?? '$2y$12$JNK.ZexaZ44xdRS3ndYpMuT60PM6rNST3AQVEzqP5rSYkHZDm6yTm';
        $matches = Hash::check($request->validated('password'), $hash);
        if (! $user || ! $matches || ! $user->is_active) {
            throw ValidationException::withMessages(['email' => ['The credentials are invalid or the account is inactive.']]);
        }

        return $user;
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        Auth::guard('web')->login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        $request->session()->put('auth_version', $user->auth_version);

        return response()->json(['message' => 'Logged in.', 'data' => new UserResource($user)]);
    }

    public function token(LoginRequest $request): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        $expires = now()->addDays((int) config('fitnext.token_expiry_days', 30));
        $token = $user->createToken($request->validated('device_name', 'api-client'), ['*'], $expires);

        return response()->json(['message' => 'API token created.', 'data' => ['user' => new UserResource($user), 'token_type' => 'Bearer', 'access_token' => $token->plainTextToken, 'expires_at' => $expires->toIso8601String()]]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['message' => 'Account loaded.', 'data' => ['user' => new UserResource($request->user()), 'memberships' => $request->user()->memberships()->with('gym')->get()->map(fn ($membership) => ['gym_id' => $membership->gym_id, 'gym_name' => $membership->gym->name, 'roles' => $membership->roles, 'status' => $membership->status, 'gym_status' => $membership->gym->status])]]);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Logged out.']);
    }

    public function revokeCurrentToken(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();
        abort_unless($token instanceof PersonalAccessToken, 422, 'Use the browser logout endpoint for session authentication.');
        $token->delete();

        return response()->json(['message' => 'Current API token revoked.']);
    }

    public function logoutAll(Request $request, AccountSessionService $sessions): JsonResponse
    {
        $sessions->revokeAll($request->user());
        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['message' => 'All sessions and API tokens revoked.']);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:254']]);
        Password::sendResetLink(['email' => strtolower(trim($data['email']))]);

        return response()->json(['message' => 'If an account exists for this email, a password reset link will be sent.']);
    }

    public function resetPassword(Request $request, AccountSessionService $sessions): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:254'], 'token' => ['required', 'string', 'max:255'], 'password' => ['required', 'confirmed', PasswordRule::min(10)->mixedCase()->numbers()]]);
        $data['email'] = strtolower(trim($data['email']));
        $status = Password::reset($data, function (User $user, string $password) use ($sessions): void {
            $sessions->revokeAll($user, $password);
            event(new PasswordReset($user));
        });
        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => [__($status)]]);
        }

        return response()->json(['message' => 'Password reset. Please log in again.']);
    }
}
