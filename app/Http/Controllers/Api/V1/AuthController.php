<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Auth\ChangeOwnPassword;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\Utilisateur;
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
        $rawLogin = $request->string('login')->toString();
        $login = $normalizer->normalize($rawLogin);
        $password = $request->string('password')->toString();

        $user = $this->resolveUserByLogin($login, $normalizer);

        if ($user === null) {
            Hash::check($password, self::DUMMY_HASH);

            throw new ApiException(
                errorCode: 'INVALID_CREDENTIALS',
                message: 'Identifiants invalides.',
                status: 401,
            );
        }

        if (! Hash::check($password, (string) $user->mot_de_passe)) {
            throw new ApiException(
                errorCode: 'INVALID_CREDENTIALS',
                message: 'Identifiants invalides.',
                status: 401,
            );
        }

        if ($user->estSuspendu()) {
            throw new ApiException(
                errorCode: 'ACCOUNT_SUSPENDED',
                message: 'Votre compte est suspendu.',
                status: 403,
            );
        }

        $tokenName = trim($request->string('device_name')->toString()) ?: self::TOKEN_NAME;
        $token = $user->createToken(mb_substr($tokenName, 0, 60))->plainTextToken;

        return ApiResponse::success([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => new UserResource($user),
        ]);
    }

    private function resolveUserByLogin(string $normalizedLogin, LoginNormalizer $normalizer): ?Utilisateur
    {
        if ($normalizedLogin === '') {
            return null;
        }

        $byIdentifier = Utilisateur::query()
            ->where('identifiant_connexion', $normalizedLogin)
            ->first();

        if ($byIdentifier !== null) {
            return $byIdentifier;
        }

        if (str_contains($normalizedLogin, '@')) {
            return Utilisateur::query()
                ->whereRaw('LOWER(email) = ?', [$normalizedLogin])
                ->first();
        }

        if (str_starts_with($normalizedLogin, '+229')) {
            $candidates = Utilisateur::query()
                ->whereNotNull('telephone')
                ->get(['id', 'telephone']);

            $match = $candidates->first(
                fn (Utilisateur $u): bool => $normalizer->normalize((string) $u->telephone) === $normalizedLogin,
            );

            return $match !== null ? Utilisateur::query()->find($match->id) : null;
        }

        // Recherche par nom de famille (insensible à la casse) uniquement si non ambiguë
        $byLastName = Utilisateur::query()
            ->whereRaw('LOWER(nom) = ?', [$normalizedLogin])
            ->limit(2)
            ->get();

        return $byLastName->count() === 1 ? $byLastName->first() : null;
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
