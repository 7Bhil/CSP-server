<?php

use App\Http\Middleware\EnsureAccountNotSuspended;
use App\Http\Middleware\ForcePasswordChange;
use App\Support\ApiException;
use App\Support\ApiResponse;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'account.active' => EnsureAccountNotSuspended::class,
            'force.password.change' => ForcePasswordChange::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            if ($e instanceof ApiException) {
                return ApiResponse::error(
                    code: $e->errorCode,
                    message: $e->getMessage(),
                    details: $e->details,
                    status: $e->status,
                );
            }

            if ($e instanceof DomainException) {
                return ApiResponse::error(
                    code: 'CONFLICT',
                    message: $e->getMessage() !== '' ? $e->getMessage() : 'Opération métier refusée.',
                    details: null,
                    status: 409,
                );
            }

            if ($e instanceof ValidationException) {
                return ApiResponse::error(
                    code: 'VALIDATION_ERROR',
                    message: 'Les données fournies sont invalides.',
                    details: $e->errors(),
                    status: 422,
                );
            }

            if ($e instanceof AuthenticationException) {
                return ApiResponse::error(
                    code: 'UNAUTHENTICATED',
                    message: 'Authentification requise.',
                    details: null,
                    status: 401,
                );
            }

            if ($e instanceof AuthorizationException || $e instanceof AccessDeniedHttpException) {
                return ApiResponse::error(
                    code: 'FORBIDDEN',
                    message: 'Action non autorisée.',
                    details: null,
                    status: 403,
                );
            }

            if ($e instanceof ModelNotFoundException || $e instanceof NotFoundHttpException) {
                return ApiResponse::error(
                    code: 'NOT_FOUND',
                    message: 'Ressource introuvable.',
                    details: null,
                    status: 404,
                );
            }

            if ($e instanceof ThrottleRequestsException) {
                return ApiResponse::error(
                    code: 'TOO_MANY_REQUESTS',
                    message: 'Trop de requêtes. Veuillez réessayer plus tard.',
                    details: null,
                    status: 429,
                    headers: $e->getHeaders(),
                );
            }

            $isDebug = (bool) config('app.debug', false);

            return ApiResponse::error(
                code: 'SERVER_ERROR',
                message: $isDebug && $e->getMessage() !== ''
                    ? $e->getMessage()
                    : 'Une erreur interne est survenue.',
                details: $isDebug ? [
                    'exception' => $e::class,
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                ] : null,
                status: 500,
            );
        });
    })->create();
