<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ForcePasswordChange
{
    public const REASON_CODE = 'MUST_CHANGE_PASSWORD';

    private const ALLOWED_ROUTES = [
        'auth.me',
        'auth.logout',
        'auth.change-password',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && $user->doit_changer_mot_de_passe && ! $request->routeIs(self::ALLOWED_ROUTES)) {
            return $this->forbiddenResponse();
        }

        return $next($request);
    }

    private function forbiddenResponse(): JsonResponse
    {
        return ApiResponse::error(
            code: 'FORBIDDEN',
            message: 'Vous devez modifier votre mot de passe avant de continuer.',
            details: ['reason' => self::REASON_CODE],
            status: 403,
        );
    }
}
