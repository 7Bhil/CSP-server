<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\Utilisateur;
use App\Support\ApiException;
use App\Support\ApiMapper;
use App\Support\ApiResponse;
use App\Support\LoginNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        ApiMapper::requirePermission($request->user(), 'gerer utilisateurs');

        $query = Utilisateur::query()->with('roles')->orderByDesc('id');

        if ($request->filled('role')) {
            $apiRole = (string) $request->query('role');
            $roleNames = match ($apiRole) {
                'admin' => ['Administrateur', 'Responsable pédagogique'],
                'teacher' => ['Enseignant'],
                'parent' => ['Parent'],
                default => [$apiRole],
            };
            $query->whereHas('roles', fn ($q) => $q->whereIn('name', $roleNames));
        }

        if ($request->filled('status')) {
            $status = (string) $request->query('status');
            if ($status === 'active') {
                $query->where('statut', Utilisateur::STATUT_ACTIF);
            } elseif ($status === 'suspended') {
                $query->where('statut', Utilisateur::STATUT_SUSPENDU);
            }
        }

        if ($request->filled('q')) {
            $term = '%'.mb_strtolower(trim((string) $request->query('q'))).'%';
            $query->where(function ($sub) use ($term): void {
                $sub->whereRaw('LOWER(prenom) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(nom) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(identifiant_connexion) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(telephone) LIKE ?', [$term]);
            });
        }

        $paginator = $query->paginate(
            ApiResponse::resolvePerPage($request),
            ['*'],
            'page',
            ApiResponse::resolvePage($request),
        );

        return ApiResponse::paginated($paginator, UserResource::class);
    }

    public function store(Request $request, LoginNormalizer $normalizer): JsonResponse
    {
        ApiMapper::requirePermission($request->user(), 'gerer utilisateurs');

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255', 'unique:utilisateurs,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['required', 'in:admin,teacher,parent'],
        ]);

        $phone = isset($validated['phone']) && trim((string) $validated['phone']) !== ''
            ? $normalizer->normalize((string) $validated['phone'])
            : null;
        $email = isset($validated['email']) && trim((string) $validated['email']) !== ''
            ? mb_strtolower(trim((string) $validated['email']))
            : null;

        $baseLogin = $phone ?? $email ?? Str::slug($validated['first_name'].'.'.$validated['last_name'], '.');
        $login = $this->ensureUniqueLogin($baseLogin);
        $tempPassword = $this->generateTemporaryPassword();
        $spatieRole = Utilisateur::spatieRoleFromApi($validated['role']);

        $user = DB::transaction(function () use ($validated, $email, $phone, $login, $tempPassword, $spatieRole): Utilisateur {
            $created = Utilisateur::query()->create([
                'prenom' => trim($validated['first_name']),
                'nom' => trim($validated['last_name']),
                'identifiant_connexion' => $login,
                'email' => $email,
                'telephone' => $phone,
                'mot_de_passe' => $tempPassword,
                'statut' => Utilisateur::STATUT_ACTIF,
                'doit_changer_mot_de_passe' => true,
            ]);

            $created->syncRoles([$spatieRole]);

            return $created->load('roles');
        });

        $payload = (new UserResource($user))->resolve($request);
        $payload['temporary_password'] = $tempPassword;

        return ApiResponse::success($payload, 201);
    }

    public function update(Request $request, int $id, LoginNormalizer $normalizer): JsonResponse
    {
        ApiMapper::requirePermission($request->user(), 'gerer utilisateurs');

        $user = Utilisateur::query()->findOrFail($id);

        $validated = $request->validate([
            'first_name' => ['sometimes', 'string', 'max:100'],
            'last_name' => ['sometimes', 'string', 'max:100'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255', 'unique:utilisateurs,email,'.$user->id],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'role' => ['sometimes', 'in:admin,teacher,parent'],
        ]);

        $updates = [];
        if (array_key_exists('first_name', $validated)) {
            $updates['prenom'] = trim($validated['first_name']);
        }
        if (array_key_exists('last_name', $validated)) {
            $updates['nom'] = trim($validated['last_name']);
        }
        if (array_key_exists('email', $validated)) {
            $updates['email'] = $validated['email'] !== null && trim($validated['email']) !== ''
                ? mb_strtolower(trim($validated['email']))
                : null;
        }
        if (array_key_exists('phone', $validated)) {
            $updates['telephone'] = $validated['phone'] !== null && trim($validated['phone']) !== ''
                ? $normalizer->normalize($validated['phone'])
                : null;
        }

        DB::transaction(function () use ($user, $updates, $validated): void {
            if ($updates !== []) {
                $user->update($updates);
            }
            if (array_key_exists('role', $validated)) {
                $user->syncRoles([Utilisateur::spatieRoleFromApi($validated['role'])]);
            }
        });

        return ApiResponse::success(new UserResource($user->refresh()->load('roles')));
    }

    public function resetPassword(Request $request, int $id): JsonResponse
    {
        ApiMapper::requirePermission($request->user(), 'gerer utilisateurs');

        $user = Utilisateur::query()->findOrFail($id);
        $tempPassword = $this->generateTemporaryPassword();

        DB::transaction(function () use ($user, $tempPassword): void {
            $user->update([
                'mot_de_passe' => $tempPassword,
                'doit_changer_mot_de_passe' => true,
            ]);
            $user->tokens()->delete();
        });

        return ApiResponse::success(['temporary_password' => $tempPassword]);
    }

    public function suspend(Request $request, int $id): JsonResponse
    {
        $actor = ApiMapper::requirePermission($request->user(), 'gerer utilisateurs');

        if ($actor->id === $id) {
            throw new ApiException('CONFLICT', 'Vous ne pouvez pas suspendre votre propre compte.', 409);
        }

        $user = Utilisateur::query()->findOrFail($id);

        DB::transaction(function () use ($user): void {
            $user->update(['statut' => Utilisateur::STATUT_SUSPENDU]);
            $user->tokens()->delete();
        });

        return ApiResponse::success(new UserResource($user->refresh()->load('roles')));
    }

    public function reactivate(Request $request, int $id): JsonResponse
    {
        ApiMapper::requirePermission($request->user(), 'gerer utilisateurs');

        $user = Utilisateur::query()->findOrFail($id);
        $user->update(['statut' => Utilisateur::STATUT_ACTIF]);

        return ApiResponse::success(new UserResource($user->refresh()->load('roles')));
    }

    private function ensureUniqueLogin(string $base): string
    {
        $candidate = mb_strtolower(trim($base)) ?: 'user';
        $suffix = 1;

        while (Utilisateur::withTrashed()->where('identifiant_connexion', $candidate)->exists()) {
            $candidate = mb_strtolower(trim($base)).$suffix;
            $suffix++;
        }

        return $candidate;
    }

    private function generateTemporaryPassword(): string
    {
        return 'Csp!'.Str::upper(Str::random(4)).random_int(1000, 9999);
    }
}
