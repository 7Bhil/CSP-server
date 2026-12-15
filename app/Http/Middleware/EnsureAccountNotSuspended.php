<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountNotSuspended
{
    private const ALLOWED_ROUTES = [
        'auth.logout',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && $user->estSuspendu()) {
            // Révocation complète de tous les jetons afin qu'aucune session ne survive à une suspension
            $user->tokens()->delete();

            if (! $request->routeIs(self::ALLOWED_ROUTES)) {
                return ApiResponse::error(
                    code: 'ACCOUNT_SUSPENDED',
                    message: 'Votre compte est suspendu.',
                    details: null,
                    status: 403,
                );
            }
        }

        return $next($request);
    }
}
