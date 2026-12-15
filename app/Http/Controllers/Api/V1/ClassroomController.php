<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ClassroomResource;
use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Inscription;
use App\Models\Matiere;
use App\Models\MatiereClasse;
use App\Models\Periode;
use App\Services\AffectationService;
use App\Services\BulletinCalculationService;
use App\Support\ApiException;
use App\Support\ApiMapper;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ClassroomController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $yearId = $request->query('academic_year_id');
        if ($yearId === null) {
            $activeYear = AnneeScolaire::query()->active()->first();
            $yearId = $activeYear?->id;
        }

        $query = Classe::query()
            ->with(['niveau', 'matieresClasses.matiere'])
            ->withCount([
                'inscriptions as inscriptions_actives_count' => fn ($q) => $q->where('statut', Inscription::STATUT_ACTIVE),
            ])
            ->orderBy('niveau_id')
            ->orderBy('nom');

        if ($yearId !== null && $yearId !== '') {
            $query->where('annee_scolaire_id', (int) $yearId);
        }

        $paginator = $query->paginate(
            ApiResponse::resolvePerPage($request),
            ['*'],
            'page',
            ApiResponse::resolvePage($request),
        );

        return ApiResponse::paginated($paginator, ClassroomResource::class);
    }

    public function store(Request $request): JsonResponse
    {
        ApiMapper::requirePermission($request->user(), 'gerer classes');

        $validated = $request->validate([
            'academic_year_id' => ['required', 'integer', 'exists:annees_scolaires,id'],
            'level_id' => ['required', 'integer', 'exists:niveaux,id'],
            'name' => ['required', 'string', 'max:100'],
        ]);

        $exists = Classe::query()
            ->where('annee_scolaire_id', (int) $validated['academic_year_id'])
            ->where('nom', $validated['name'])
            ->exists();

        if ($exists) {
            throw new ApiException('CONFLICT', 'Une classe portant ce nom existe déjà pour cette année scolaire.', 409);
        }

        $classe = Classe::query()->create([
            'annee_scolaire_id' => (int) $validated['academic_year_id'],
            'niveau_id' => (int) $validated['level_id'],
            'nom' => $validated['name'],
        ])->load(['niveau', 'matieresClasses.matiere']);

        return ApiResponse::success(new ClassroomResource($classe), 201);
    }

    public function setSubjects(Request $request, int $id, AffectationService $service): JsonResponse
    {
        $actor = ApiMapper::requirePermission($request->user(), 'gerer classes');
        $classe = Classe::query()->findOrFail($id);

        $validated = $request->validate([
            'subjects' => ['required', 'array'],
            'subjects.*.subject_id' => ['required', 'integer', 'exists:matieres,id'],
            'subjects.*.coefficient' => ['required', 'numeric', 'gt:0', 'lte:100'],
        ]);

        DB::transaction(function () use ($classe, $validated, $service, $actor): void {
            $keepIds = [];

            foreach ($validated['subjects'] as $item) {
                $matiere = Matiere::query()->findOrFail((int) $item['subject_id']);
                $service->associerMatiereAClasse($classe, $matiere, (float) $item['coefficient'], $actor);
                $keepIds[] = $matiere->id;
            }

            MatiereClasse::query()
                ->where('classe_id', $classe->id)
                ->when($keepIds !== [], fn ($q) => $q->whereNotIn('matiere_id', $keepIds))
                ->delete();
        });

        $classe->load(['niveau', 'matieresClasses.matiere']);

        return ApiResponse::success(new ClassroomResource($classe));
    }

    public function bulletins(Request $request, int $id, BulletinCalculationService $bulletinService): JsonResponse
    {
        ApiMapper::requireAdmin($request->user());

        $classe = Classe::query()->with('anneeScolaire')->findOrFail($id);

        $period = $request->filled('period_id')
            ? Periode::query()->findOrFail((int) $request->query('period_id'))
            : (Periode::query()
                ->where('annee_scolaire_id', $classe->annee_scolaire_id)
                ->where('statut', Periode::STATUT_ACTIVE)
                ->orderBy('ordre')
                ->first()
                ?? Periode::query()
                    ->where('annee_scolaire_id', $classe->annee_scolaire_id)
                    ->orderBy('ordre')
                    ->first());

        if ($period === null) {
            throw new ApiException('NOT_FOUND', 'Aucune période définie pour cette classe.', 404);
        }

        return ApiResponse::success(
            $bulletinService->computeClassBulletins($classe, $period, $request),
        );
    }
}
