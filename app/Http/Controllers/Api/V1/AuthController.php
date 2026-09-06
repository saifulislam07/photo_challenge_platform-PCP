<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

/**
 * Tokens for the mobile client.
 *
 * Bearer tokens rather than session cookies: the Flutter app is not a
 * same-origin SPA, and nothing here should be reachable from a browser
 * carrying somebody's web session -- see config/sanctum.php, where the
 * stateful domain list is deliberately empty.
 */
class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
            'device_name' => ['required', 'string', 'max:255'],
        ]);

        $user = User::query()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
        ]);

        // The same verification mail the web flow sends. Uploading is gated on
        // it either way, so an app that skipped it would create accounts that
        // cannot take part.
        $user->sendEmailVerificationNotification();

        return response()->json([
            'token' => $user->createToken($data['device_name'])->plainTextToken,
            'user' => (new UserResource($user))->self(),
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            // Named so a member can revoke one device without signing out
            // everywhere -- which is the whole reason to have named tokens.
            'device_name' => ['required', 'string', 'max:255'],
        ]);

        $user = User::query()->where('email', $data['email'])->first();

        // One message for both cases: saying "no such account" tells whoever
        // is asking which addresses are registered here.
        if ($user === null || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        return response()->json([
            'token' => $user->createToken($data['device_name'])->plainTextToken,
            'user' => (new UserResource($user))->self(),
        ]);
    }

    /**
     * Revokes the token that made this request, and nothing else.
     *
     * Signing out on a phone must not sign the member out of their tablet.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => __('Signed out.')]);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);

        Password::sendResetLink($data);

        // The same answer either way, for the same reason as login: the
        // response must not reveal whether the address has an account.
        return response()->json([
            'message' => __('If that address has an account, a reset link is on its way.'),
        ]);
    }
}
