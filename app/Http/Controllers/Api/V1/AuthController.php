<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Auth\ChangeOwnPassword;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\ApiException;
use App\Support\ApiResponse;
use App\Support\LoginNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    private const TOKEN_NAME = 'api';

    /**
     * Hash factice de coût 12 pour égaliser le temps de réponse si le compte n'existe pas.
     */
    private const DUMMY_HASH = '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

    public function login(LoginRequest $request, LoginNormalizer $normalizer): JsonResponse
    {
        $login = $normalizer->normalize($request->string('login')->toString());
        $password = $request->string('password')->toString();

        $user = User::where('login', $login)->first();

        if ($user === null) {
            Hash::check($password, self::DUMMY_HASH);

            throw new ApiException(
                errorCode: 'INVALID_CREDENTIALS',
                message: 'Identifiants invalides.',
                status: 401,
            );
        }

        if (! Hash::check($password, $user->password)) {
            throw new ApiException(
                errorCode: 'INVALID_CREDENTIALS',
                message: 'Identifiants invalides.',
                status: 401,
            );
        }

        if ($user->is_suspended) {
            throw new ApiException(
                errorCode: 'ACCOUNT_SUSPENDED',
                message: 'Votre compte est suspendu.',
                status: 403,
            );
        }

        $token = $user->createToken(self::TOKEN_NAME)->plainTextToken;

        return ApiResponse::success([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => new UserResource($user),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user === null) {
            throw new ApiException(
                errorCode: 'UNAUTHENTICATED',
                message: 'Authentification requise.',
                status: 401,
            );
        }

        $user->currentAccessToken()?->delete();

        return ApiResponse::success([
            'message' => 'Déconnexion réussie.',
        ]);
    }

    public function logoutAll(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user === null) {
            throw new ApiException(
                errorCode: 'UNAUTHENTICATED',
                message: 'Authentification requise.',
                status: 401,
            );
        }

        $user->tokens()->delete();

        return ApiResponse::success([
            'message' => 'Toutes les sessions ont été déconnectées.',
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user === null) {
            throw new ApiException(
                errorCode: 'UNAUTHENTICATED',
                message: 'Authentification requise.',
                status: 401,
            );
        }

        return ApiResponse::success(new UserResource($user));
    }

    public function changePassword(ChangePasswordRequest $request, ChangeOwnPassword $action): JsonResponse
    {
        $user = $request->user();

        if ($user === null) {
            throw new ApiException(
                errorCode: 'UNAUTHENTICATED',
                message: 'Authentification requise.',
                status: 401,
            );
        }

        $action->execute(
            user: $user,
            newPassword: $request->string('new_password')->toString(),
        );

        return ApiResponse::success([
            'message' => 'Mot de passe modifié avec succès.',
        ]);
    }
}
