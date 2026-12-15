<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\StudentDetailResource;
use App\Http\Resources\StudentResource;
use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Eleve;
use App\Models\Inscription;
use App\Models\TuteurLegal;
use App\Models\Utilisateur;
use App\Services\InscriptionService;
use App\Services\TuteurLegalService;
use App\Support\ApiMapper;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StudentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Eleve::query()
            ->with(['inscriptions.anneeScolaire', 'inscriptions.classe.niveau'])
            ->orderBy('nom')
            ->orderBy('prenom');

        if ($request->filled('q')) {
            $term = '%'.mb_strtolower(trim((string) $request->query('q'))).'%';
            $query->where(function ($sub) use ($term): void {
                $sub->whereRaw('LOWER(nom) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(prenom) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(matricule) LIKE ?', [$term]);
            });
        }

        if ($request->filled('classroom_id')) {
            $classroomId = (int) $request->query('classroom_id');
            $query->whereHas('inscriptions', fn ($q) => $q->where('classe_id', $classroomId));
        }

        if ($request->filled('status')) {
            $status = (string) $request->query('status');
            $activeYearId = AnneeScolaire::query()->active()->value('id');

            if ($status === 'active') {
                $query->whereHas('inscriptions', function ($q) use ($activeYearId): void {
                    $q->where('statut', Inscription::STATUT_ACTIVE);
                    if ($activeYearId !== null) {
                        $q->where('annee_scolaire_id', $activeYearId);
                    }
                });
            } elseif ($status === 'inactive') {
                $query->whereHas('inscriptions', function ($q) use ($activeYearId): void {
                    $q->whereIn('statut', [Inscription::STATUT_INACTIVE, Inscription::STATUT_TRANSFEREE]);
                    if ($activeYearId !== null) {
                        $q->where('annee_scolaire_id', $activeYearId);
                    }
                });
            } elseif ($status === 'former') {
                $query->whereDoesntHave('inscriptions', function ($q) use ($activeYearId): void {
                    if ($activeYearId !== null) {
                        $q->where('annee_scolaire_id', $activeYearId);
                    }
                });
            }
        }

        $paginator = $query->paginate(
            ApiResponse::resolvePerPage($request),
            ['*'],
            'page',
            ApiResponse::resolvePage($request),
        );

        return ApiResponse::paginated($paginator, StudentResource::class);
    }

    public function store(Request $request, InscriptionService $inscriptionService): JsonResponse
    {
        $actor = ApiMapper::requirePermission($request->user(), 'gerer eleves');

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'birth_date' => ['required', 'date'],
            'sex' => ['required', 'in:F,M'],
            'matricule' => ['nullable', 'string', 'max:50', 'unique:eleves,matricule'],
            'classroom_id' => ['nullable', 'integer', 'exists:classes,id'],
        ]);

        $matricule = isset($validated['matricule']) && trim((string) $validated['matricule']) !== ''
            ? strtoupper(trim((string) $validated['matricule']))
            : $this->generateMatricule();

        $student = DB::transaction(function () use ($validated, $matricule, $inscriptionService, $actor): Eleve {
            $created = Eleve::query()->create([
                'matricule' => $matricule,
                'prenom' => trim($validated['first_name']),
                'nom' => trim($validated['last_name']),
                'date_naissance' => $validated['birth_date'],
                'sexe' => $validated['sex'],
            ]);

            if (! empty($validated['classroom_id'])) {
                $classe = Classe::query()->with('anneeScolaire')->findOrFail((int) $validated['classroom_id']);
                $inscriptionService->inscrire($created, $classe->anneeScolaire, $classe, $actor);
            }

            return $created->load(['inscriptions.anneeScolaire', 'inscriptions.classe.niveau']);
        });

        return ApiResponse::success(new StudentResource($student), 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $student = Eleve::query()
            ->with(['inscriptions.anneeScolaire', 'inscriptions.classe.niveau', 'tuteursLegaux.utilisateur'])
            ->findOrFail($id);

        return ApiResponse::success(new StudentDetailResource($student));
    }

    public function setGuardians(Request $request, int $id, TuteurLegalService $service): JsonResponse
    {
        ApiMapper::requirePermission($request->user(), 'gerer eleves');

        $student = Eleve::query()->findOrFail($id);

        $validated = $request->validate([
            'guardians' => ['required', 'array'],
            'guardians.*.user_id' => ['required', 'integer', 'exists:utilisateurs,id'],
            'guardians.*.relationship' => ['required', 'in:father,mother,guardian,other'],
        ]);

        DB::transaction(function () use ($student, $validated, $service): void {
            $keepIds = [];

            foreach ($validated['guardians'] as $item) {
                $parent = Utilisateur::query()->findOrFail((int) $item['user_id']);
                $service->lierParent($parent, $student, $item['relationship']);
                $keepIds[] = $parent->id;
            }

            TuteurLegal::query()
                ->where('eleve_id', $student->id)
                ->when($keepIds !== [], fn ($q) => $q->whereNotIn('utilisateur_id', $keepIds))
                ->delete();
        });

        $student->load(['inscriptions.anneeScolaire', 'inscriptions.classe.niveau', 'tuteursLegaux.utilisateur']);

        return ApiResponse::success(new StudentDetailResource($student));
    }

    private function generateMatricule(): string
    {
        $year = now()->format('Y');

        do {
            $candidate = 'CSP-'.$year.'-'.Str::upper(Str::random(4));
        } while (Eleve::withTrashed()->where('matricule', $candidate)->exists());

        return $candidate;
    }
}
