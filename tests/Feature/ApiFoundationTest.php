<?php

namespace Tests\Feature;

use App\Support\ApiDate;
use App\Support\ApiException;
use App\Support\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Tests\TestCase;

class ApiFoundationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->registerTestRoutes();
    }

    public function test_success_envelope_with_explicit_null_and_utf8(): void
    {
        $response = $this->get('/api/v1/_test/success');

        $response->assertStatus(200)
            ->assertExactJson([
                'data' => [
                    'id' => 42,
                    'label' => 'Élève évalué',
                    'is_active' => true,
                    'deleted_at' => null,
                ],
            ]);
    }

    public function test_paginated_envelope_and_per_page_cap(): void
    {
        $response = $this->get('/api/v1/_test/paginated?per_page=500&page=2');

        $response->assertStatus(200)
            ->assertExactJson([
                'data' => [
                    ['id' => 1],
                    ['id' => 2],
                ],
                'meta' => [
                    'page' => 2,
                    'per_page' => 100,
                    'total' => 102,
                    'last_page' => 2,
                ],
            ]);
    }

    public function test_paginated_defaults_to_page_1_and_per_page_20(): void
    {
        $response = $this->get('/api/v1/_test/paginated');

        $response->assertStatus(200)
            ->assertJsonPath('meta.page', 1)
            ->assertJsonPath('meta.per_page', 20);
    }

    public function test_unauthenticated_returns_401_json_without_accept_header(): void
    {
        $response = $this->get('/api/v1/_test/401');

        $response->assertStatus(401)
            ->assertExactJson([
                'error' => [
                    'code' => 'UNAUTHENTICATED',
                    'message' => 'Authentification requise.',
                    'details' => null,
                ],
            ]);
    }

    public function test_authorization_exception_returns_403_json(): void
    {
        $this->get('/api/v1/_test/403-authz')
            ->assertStatus(403)
            ->assertExactJson([
                'error' => [
                    'code' => 'FORBIDDEN',
                    'message' => 'Action non autorisée.',
                    'details' => null,
                ],
            ]);

        $this->get('/api/v1/_test/403-http')
            ->assertStatus(403)
            ->assertExactJson([
                'error' => [
                    'code' => 'FORBIDDEN',
                    'message' => 'Action non autorisée.',
                    'details' => null,
                ],
            ]);
    }

    public function test_not_found_returns_404_json(): void
    {
        $this->get('/api/v1/_test/404-model')
            ->assertStatus(404)
            ->assertExactJson([
                'error' => [
                    'code' => 'NOT_FOUND',
                    'message' => 'Ressource introuvable.',
                    'details' => null,
                ],
            ]);

        $this->get('/api/v1/_test/route-inexistante')
            ->assertStatus(404)
            ->assertExactJson([
                'error' => [
                    'code' => 'NOT_FOUND',
                    'message' => 'Ressource introuvable.',
                    'details' => null,
                ],
            ]);
    }

    public function test_conflict_via_api_exception_returns_409_json(): void
    {
        $response = $this->get('/api/v1/_test/409');

        $response->assertStatus(409)
            ->assertExactJson([
                'error' => [
                    'code' => 'CONFLICT',
                    'message' => 'Cet enregistrement existe déjà.',
                    'details' => ['field' => 'code'],
                ],
            ]);
    }

    public function test_validation_exception_returns_422_with_dotted_keys_in_french(): void
    {
        app()->setLocale('fr');

        $response = $this->post('/api/v1/_test/422', [
            'grades' => [
                ['value' => 'not-an-integer'],
            ],
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonPath('error.message', 'Les données fournies sont invalides.')
            ->assertJsonStructure([
                'error' => [
                    'code',
                    'message',
                    'details' => ['grades.0.value'],
                ],
            ]);

        $details = $response->json('error.details');
        $this->assertArrayHasKey('grades.0.value', $details);
        $this->assertStringContainsString('entier', $details['grades.0.value'][0]);
    }

    public function test_throttle_exception_returns_429_json(): void
    {
        $response = $this->get('/api/v1/_test/429');

        $response->assertStatus(429)
            ->assertExactJson([
                'error' => [
                    'code' => 'TOO_MANY_REQUESTS',
                    'message' => 'Trop de requêtes. Veuillez réessayer plus tard.',
                    'details' => null,
                ],
            ]);
    }

    public function test_server_error_hides_details_when_debug_is_false(): void
    {
        config()->set('app.debug', false);

        $response = $this->get('/api/v1/_test/500');

        $response->assertStatus(500)
            ->assertExactJson([
                'error' => [
                    'code' => 'SERVER_ERROR',
                    'message' => 'Une erreur interne est survenue.',
                    'details' => null,
                ],
            ]);
    }

    public function test_server_error_exposes_details_when_debug_is_true(): void
    {
        config()->set('app.debug', true);

        $response = $this->get('/api/v1/_test/500');

        $response->assertStatus(500)
            ->assertJsonPath('error.code', 'SERVER_ERROR')
            ->assertJsonPath('error.message', 'Erreur technique sensible')
            ->assertJsonStructure([
                'error' => [
                    'code',
                    'message',
                    'details' => ['exception', 'file', 'line'],
                ],
            ]);
    }

    public function test_api_date_converts_explicitly_to_utc_without_microseconds(): void
    {
        $parisDate = CarbonImmutable::parse('2026-12-07 09:30:00.123456', 'Europe/Paris');

        $this->assertSame('2026-12-07T08:30:00Z', ApiDate::toDateTimeString($parisDate));
        $this->assertSame('2026-12-07', ApiDate::toDateString($parisDate));
        $this->assertNull(ApiDate::toDateTimeString(null));
        $this->assertNull(ApiDate::toDateString(null));
    }

    public function test_cors_and_sanctum_configuration(): void
    {
        $this->assertSame(['api/*'], config('cors.paths'));
        $this->assertFalse(config('cors.supports_credentials'));
        $this->assertContains('Retry-After', config('cors.exposed_headers'));
        $this->assertContains('http://localhost:5173', config('cors.allowed_origins'));
        $this->assertSame('UTC', config('app.timezone'));

        $response = $this->withHeaders(['Origin' => 'http://localhost:5173'])
            ->get('/api/v1/_test/success');

        $response->assertStatus(200)
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173');
        $this->assertStringContainsString(
            'Retry-After',
            (string) $response->headers->get('Access-Control-Expose-Headers'),
        );
    }

    private function registerTestRoutes(): void
    {
        Route::prefix('api/v1/_test')->group(function (): void {
            Route::get('/success', fn () => ApiResponse::success([
                'id' => 42,
                'label' => 'Élève évalué',
                'is_active' => true,
                'deleted_at' => null,
            ]));

            Route::get('/paginated', function (Request $request) {
                $perPage = ApiResponse::resolvePerPage($request);
                $page = ApiResponse::resolvePage($request);

                $paginator = new LengthAwarePaginator(
                    items: [['id' => 1], ['id' => 2]],
                    total: 102,
                    perPage: $perPage,
                    currentPage: $page,
                );

                return ApiResponse::paginated($paginator, TestItemResource::class);
            });

            Route::get('/401', fn () => throw new AuthenticationException);
            Route::get('/403-authz', fn () => throw new AuthorizationException);
            Route::get('/403-http', fn () => throw new AccessDeniedHttpException);
            Route::get('/404-model', fn () => throw new ModelNotFoundException);
            Route::get('/409', fn () => throw ApiException::conflict(
                'Cet enregistrement existe déjà.',
                ['field' => 'code'],
            ));

            Route::post('/422', function (Request $request): void {
                $request->validate([
                    'grades.*.value' => ['required', 'integer'],
                ]);
            });

            Route::get('/429', fn () => throw new ThrottleRequestsException);
            Route::get('/500', fn () => throw new RuntimeException('Erreur technique sensible'));
        });
    }
}

class TestItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource['id'],
        ];
    }
}
