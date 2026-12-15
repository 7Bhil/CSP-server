<?php

namespace Tests\Feature;

use App\Http\Middleware\ForcePasswordChange;
use App\Models\Utilisateur;
use App\Support\ApiResponse;
use Database\Seeders\RolesEtPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesEtPermissionsSeeder::class);

        Route::middleware(['auth:sanctum', 'account.active', 'force.password.change'])
            ->get('/api/v1/_test/protected', fn () => ApiResponse::success(['ok' => true]));
    }

    public function test_login_with_email_normalizes_and_returns_token_and_user_resource(): void
    {
        $user = Utilisateur::factory()->create([
            'prenom' => 'Jean',
            'nom' => 'Dupont',
            'identifiant_connexion' => 'jean@example.com',
            'email' => 'jean@example.com',
            'mot_de_passe' => 'SecretPass123!',
            'doit_changer_mot_de_passe' => true,
        ]);
        $user->assignRole('Enseignant');

        $response = $this->postJson('/api/v1/auth/login', [
            'login' => '  Jean@Example.COM ',
            'password' => 'SecretPass123!',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.first_name', 'Jean')
            ->assertJsonPath('data.user.last_name', 'Dupont')
            ->assertJsonPath('data.user.login', 'jean@example.com')
            ->assertJsonPath('data.user.role', 'teacher')
            ->assertJsonPath('data.user.status', 'active')
            ->assertJsonPath('data.user.must_change_password', true)
            ->assertJsonMissingPath('data.user.password')
            ->assertJsonMissingPath('data.user.mot_de_passe')
            ->assertJsonMissingPath('data.user.remember_token');

        $this->assertNotEmpty($response->json('data.token'));
    }

    public function test_login_with_last_name_resolves_unique_user(): void
    {
        $user = Utilisateur::factory()->create([
            'prenom' => 'Marthe',
            'nom' => 'SOSSOU',
            'identifiant_connexion' => '+22901000005',
            'telephone' => '+22901000005',
            'mot_de_passe' => 'SecretPass123!',
        ]);
        $user->assignRole('Parent');

        $this->postJson('/api/v1/auth/login', [
            'login' => 'SOSSOU',
            'password' => 'SecretPass123!',
        ])
            ->assertStatus(200)
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.role', 'parent');
    }

    public function test_login_with_equivalent_benin_phone_formats_resolves_same_user(): void
    {
        $user = Utilisateur::factory()->create([
            'identifiant_connexion' => '+2290197000000',
            'telephone' => '+2290197000000',
            'email' => null,
            'mot_de_passe' => 'SecretPass123!',
        ]);

        foreach (['01 97 00 00 00', '97 00 00 00', '002290197000000', '+229 01-97-00-00-00'] as $index => $variant) {
            $response = $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$index}"])
                ->postJson('/api/v1/auth/login', [
                    'login' => $variant,
                    'password' => 'SecretPass123!',
                ]);

            $response->assertStatus(200)
                ->assertJsonPath('data.user.id', $user->id);
        }
    }

    public function test_anti_enumeration_returns_strictly_identical_401_body(): void
    {
        $validCredential = 'valid-credential-fixture';
        $wrongCredential = 'wrong-credential-fixture';

        Utilisateur::factory()->create([
            'identifiant_connexion' => 'active@example.com',
            'mot_de_passe' => $validCredential,
        ]);

        Utilisateur::factory()->suspended()->create([
            'identifiant_connexion' => 'suspended@example.com',
            'mot_de_passe' => $validCredential,
        ]);

        $nonExistent = $this->postJson('/api/v1/auth/login', [
            'login' => 'unknown@example.com',
            'password' => $wrongCredential,
        ]);

        $wrongPassword = $this->postJson('/api/v1/auth/login', [
            'login' => 'active@example.com',
            'password' => $wrongCredential,
        ]);

        $suspendedWrongPassword = $this->postJson('/api/v1/auth/login', [
            'login' => 'suspended@example.com',
            'password' => $wrongCredential,
        ]);

        $invalidFormat = $this->postJson('/api/v1/auth/login', [
            'login' => 'not-a-valid-phone-or-email',
            'password' => $wrongCredential,
        ]);

        foreach ([$nonExistent, $wrongPassword, $suspendedWrongPassword, $invalidFormat] as $response) {
            $response->assertStatus(401)
                ->assertExactJson([
                    'error' => [
                        'code' => 'INVALID_CREDENTIALS',
                        'message' => 'Identifiants invalides.',
                        'details' => null,
                    ],
                ]);
        }

        $this->assertSame($nonExistent->getContent(), $wrongPassword->getContent());
        $this->assertSame($nonExistent->getContent(), $suspendedWrongPassword->getContent());
    }

    public function test_suspended_account_with_valid_password_returns_403_account_suspended(): void
    {
        Utilisateur::factory()->suspended()->create([
            'identifiant_connexion' => 'suspended@example.com',
            'mot_de_passe' => 'CorrectPass123!',
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'login' => 'suspended@example.com',
            'password' => 'CorrectPass123!',
        ]);

        $response->assertStatus(403)
            ->assertExactJson([
                'error' => [
                    'code' => 'ACCOUNT_SUSPENDED',
                    'message' => 'Votre compte est suspendu.',
                    'details' => null,
                ],
            ]);
    }

    public function test_login_rate_limiter_blocks_6th_attempt_per_normalized_login_and_ip_with_retry_after(): void
    {
        $variants = [
            'Jean@X.com ',
            'jean@x.com',
            ' JEAN@x.COM',
            'jean@X.com',
            'jean@x.com ',
        ];

        foreach ($variants as $login) {
            $this->postJson('/api/v1/auth/login', [
                'login' => $login,
                'password' => 'WrongPass!',
            ])->assertStatus(401);
        }

        $sixth = $this->postJson('/api/v1/auth/login', [
            'login' => 'jean@x.com',
            'password' => 'WrongPass!',
        ]);

        $sixth->assertStatus(429)
            ->assertJsonPath('error.code', 'TOO_MANY_REQUESTS')
            ->assertHeader('Retry-After');
    }

    public function test_login_rate_limiter_blocks_21st_attempt_per_ip_with_retry_after(): void
    {
        for ($i = 1; $i <= 20; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'login' => "user{$i}@example.com",
                'password' => 'WrongPass!',
            ])->assertStatus(401);
        }

        $twentyFirst = $this->postJson('/api/v1/auth/login', [
            'login' => 'user21@example.com',
            'password' => 'WrongPass!',
        ]);

        $twentyFirst->assertStatus(429)
            ->assertJsonPath('error.code', 'TOO_MANY_REQUESTS')
            ->assertHeader('Retry-After');
    }

    public function test_multiple_logins_issue_parallel_valid_tokens(): void
    {
        Utilisateur::factory()->create([
            'identifiant_connexion' => 'multi@example.com',
            'mot_de_passe' => 'SecretPass123!',
        ]);

        $token1 = $this->postJson('/api/v1/auth/login', [
            'login' => 'multi@example.com',
            'password' => 'SecretPass123!',
        ])->json('data.token');

        $token2 = $this->postJson('/api/v1/auth/login', [
            'login' => 'multi@example.com',
            'password' => 'SecretPass123!',
        ])->json('data.token');

        $this->assertNotSame($token1, $token2);

        $this->withToken($token1)->getJson('/api/v1/auth/me')->assertStatus(200);
        $this->withToken($token2)->getJson('/api/v1/auth/me')->assertStatus(200);
    }

    public function test_must_change_password_blocks_protected_routes_except_me_logout_and_change_password(): void
    {
        $user = Utilisateur::factory()->mustChangePassword()->create();
        $token = $user->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/_test/protected')
            ->assertStatus(403)
            ->assertExactJson([
                'error' => [
                    'code' => 'FORBIDDEN',
                    'message' => 'Vous devez modifier votre mot de passe avant de continuer.',
                    'details' => ['reason' => ForcePasswordChange::REASON_CODE],
                ],
            ]);

        $this->withToken($token)
            ->postJson('/api/v1/auth/logout-all')
            ->assertStatus(403)
            ->assertJsonPath('error.details.reason', ForcePasswordChange::REASON_CODE);

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertStatus(200);
        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertStatus(200);
    }

    public function test_suspended_user_with_existing_token_is_blocked_everywhere_except_logout(): void
    {
        $user = Utilisateur::factory()->create();
        $token = $user->createToken('api')->plainTextToken;

        $user->update(['statut' => Utilisateur::STATUT_SUSPENDU]);

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'ACCOUNT_SUSPENDED');

        $this->withToken($token)
            ->postJson('/api/v1/auth/logout-all')
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'ACCOUNT_SUSPENDED');

        $this->withToken($token)
            ->postJson('/api/v1/auth/change-password', [
                'current_password' => 'password',
                'new_password' => 'NewValidPass123!',
            ])
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'ACCOUNT_SUSPENDED');

        $this->withToken($token)
            ->postJson('/api/v1/auth/logout')
            ->assertStatus(200)
            ->assertExactJson([
                'data' => [
                    'message' => 'Déconnexion réussie.',
                ],
            ]);
    }

    public function test_change_password_validates_current_password_and_different_rule(): void
    {
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('', 200)]);

        $user = Utilisateur::factory()->create(['mot_de_passe' => 'OldPassword123!']);
        $token = $user->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/auth/change-password', [
                'current_password' => 'WrongPassword!',
                'new_password' => 'NewPassword123!',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonStructure(['error' => ['details' => ['current_password']]]);

        $this->withToken($token)
            ->postJson('/api/v1/auth/change-password', [
                'current_password' => 'OldPassword123!',
                'new_password' => 'OldPassword123!',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonStructure(['error' => ['details' => ['new_password']]]);
    }

    public function test_change_password_rejects_compromised_password_via_hibp(): void
    {
        $password = 'Compromised123!';
        $sha1 = strtoupper(sha1($password));
        $prefix = substr($sha1, 0, 5);
        $suffix = substr($sha1, 5);

        Http::fake([
            "api.pwnedpasswords.com/range/{$prefix}" => Http::response("{$suffix}:42\r\n", 200),
        ]);

        $user = Utilisateur::factory()->create(['mot_de_passe' => 'OldPassword123!']);
        $token = $user->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/auth/change-password', [
                'current_password' => 'OldPassword123!',
                'new_password' => $password,
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonStructure(['error' => ['details' => ['new_password']]]);
    }

    public function test_change_password_is_fail_open_when_hibp_returns_500(): void
    {
        Http::fake([
            'api.pwnedpasswords.com/*' => Http::response('Service Unavailable', 500),
        ]);

        $user = Utilisateur::factory()->mustChangePassword()->create(['mot_de_passe' => 'OldPassword123!']);
        $token = $user->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/auth/change-password', [
                'current_password' => 'OldPassword123!',
                'new_password' => 'BrandNewPass987!',
            ])
            ->assertStatus(200)
            ->assertExactJson([
                'data' => [
                    'message' => 'Mot de passe modifié avec succès.',
                ],
            ]);

        $this->assertFalse($user->fresh()->doit_changer_mot_de_passe);
    }

    public function test_change_password_keeps_current_token_and_revokes_other_tokens(): void
    {
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('', 200)]);

        $user = Utilisateur::factory()->mustChangePassword()->create(['mot_de_passe' => 'OldPassword123!']);
        $currentToken = $user->createToken('api')->plainTextToken;
        $otherToken = $user->createToken('api')->plainTextToken;

        $this->withToken($currentToken)
            ->postJson('/api/v1/auth/change-password', [
                'current_password' => 'OldPassword123!',
                'new_password' => 'BrandNewPass987!',
            ])
            ->assertStatus(200)
            ->assertExactJson([
                'data' => [
                    'message' => 'Mot de passe modifié avec succès.',
                ],
            ]);

        $this->assertFalse($user->fresh()->doit_changer_mot_de_passe);

        // Current token stays valid
        $this->withToken($currentToken)->getJson('/api/v1/auth/me')->assertStatus(200);

        // Reset auth guard cache between requests in the same test
        $this->app['auth']->forgetGuards();

        // Other token is revoked
        $this->withToken($otherToken)->getJson('/api/v1/auth/me')->assertStatus(401);
    }

    public function test_change_password_rate_limiter_blocks_6th_attempt_with_retry_after(): void
    {
        $user = Utilisateur::factory()->create(['mot_de_passe' => 'OldPassword123!']);
        $token = $user->createToken('api')->plainTextToken;

        for ($i = 0; $i < 5; $i++) {
            $this->withToken($token)
                ->postJson('/api/v1/auth/change-password', [
                    'current_password' => 'WrongPassword!',
                    'new_password' => 'BrandNewPass987!',
                ])
                ->assertStatus(422);
        }

        $this->withToken($token)
            ->postJson('/api/v1/auth/change-password', [
                'current_password' => 'WrongPassword!',
                'new_password' => 'BrandNewPass987!',
            ])
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'TOO_MANY_REQUESTS')
            ->assertHeader('Retry-After');
    }

    public function test_logout_revokes_only_current_token(): void
    {
        $user = Utilisateur::factory()->create();
        $token1 = $user->createToken('api')->plainTextToken;
        $token2 = $user->createToken('api')->plainTextToken;

        $this->withToken($token1)
            ->postJson('/api/v1/auth/logout')
            ->assertStatus(200)
            ->assertExactJson([
                'data' => [
                    'message' => 'Déconnexion réussie.',
                ],
            ]);

        $this->app['auth']->forgetGuards();

        $this->withToken($token1)->getJson('/api/v1/auth/me')->assertStatus(401);
        $this->withToken($token2)->getJson('/api/v1/auth/me')->assertStatus(200);
    }

    public function test_logout_all_revokes_all_tokens(): void
    {
        $user = Utilisateur::factory()->create();
        $token1 = $user->createToken('api')->plainTextToken;
        $token2 = $user->createToken('api')->plainTextToken;

        $this->withToken($token1)
            ->postJson('/api/v1/auth/logout-all')
            ->assertStatus(200)
            ->assertExactJson([
                'data' => [
                    'message' => 'Toutes les sessions ont été déconnectées.',
                ],
            ]);

        $this->app['auth']->forgetGuards();

        $this->withToken($token1)->getJson('/api/v1/auth/me')->assertStatus(401);
        $this->withToken($token2)->getJson('/api/v1/auth/me')->assertStatus(401);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_expired_token_returns_401_unauthenticated(): void
    {
        $user = Utilisateur::factory()->create();
        $tokenResult = $user->createToken('api', ['*'], now()->subMinute());

        $this->withToken($tokenResult->plainTextToken)
            ->getJson('/api/v1/auth/me')
            ->assertStatus(401)
            ->assertExactJson([
                'error' => [
                    'code' => 'UNAUTHENTICATED',
                    'message' => 'Authentification requise.',
                    'details' => null,
                ],
            ]);
    }
}
