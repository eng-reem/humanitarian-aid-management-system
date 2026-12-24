<?php

namespace App\Modules\Core\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Support\Audit;
use App\Modules\Core\Support\TwoFactor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/** Token issue/revoke for API clients (Postman, a field app, a cash agent). */
class TokenController extends Controller
{
    public const ABILITIES = [
        'projects:read', 'projects:write',
        'beneficiaries:read', 'beneficiaries:write', 'beneficiaries:reveal',
        'distributions:read', 'distributions:write',
        'reports:read', 'feedback:create',
    ];

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
            'device_name' => 'required|string|max:100',
            'code' => 'nullable|string|max:20',       // authenticator code or a recovery code, when two-step sign-in is on
            'abilities' => 'nullable|array',
            'abilities.*' => ['string', Rule::in(self::ABILITIES)],
        ]);
        $user = User::where('email', $data['email'])->first();
        if (! $user || ! $user->is_active || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }
        if (TwoFactor::enabled($user)) {
            $twoFactor = app(TwoFactor::class);
            $code = $data['code'] ?? null;
            if (! $twoFactor->verifyCode($user, $code) && ! $twoFactor->useRecoveryCode($user, $code)) {
                Audit::record('auth.two_factor_failed', $user, ['method' => 'api'], $user->id);
                throw ValidationException::withMessages(['code' => __('auth.two_factor_failed')]);
            }
        } elseif (TwoFactor::requiredFor($user)) {
            return response()->json(['message' => __('auth.two_factor_setup_required'), 'code' => 'two_factor_setup_required'], 403);
        }

        $token = $user->createToken($data['device_name'], $data['abilities'] ?? self::ABILITIES, now()->addDays(90));
        Audit::record('api.token_created', $user, ['abilities' => $token->accessToken->abilities], $user->id);

        return response()->json([
            'token' => $token->plainTextToken,
            'abilities' => $token->accessToken->abilities,
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
        ], 201);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('office');

        return response()->json(['data' => [
            'name' => $user->name,
            'email' => $user->email,
            'office' => $user->office?->name,
            'roles' => $user->getRoleNames(),
            'token_abilities' => $user->currentAccessToken() instanceof PersonalAccessToken ? $user->currentAccessToken()->abilities : null,
        ]]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(null, 204);
    }
}
