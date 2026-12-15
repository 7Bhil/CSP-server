<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AcademicYearResource;
use App\Http\Resources\LevelResource;
use App\Http\Resources\StudentRefResource;
use App\Models\AffectationEnseignant;
use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Inscription;
use App\Models\MatiereClasse;
use App\Models\Periode;
use App\Services\AnneeScolaireService;
use App\Support\ApiException;
use App\Support\ApiMapper;
use App\Support\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AcademicYearController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $years = AnneeScolaire::query()
            ->with('periodes')
            ->orderByDesc('date_debut')
            ->get();

        return ApiResponse::success(
            $years->map(fn (AnneeScolaire $y): array => (new AcademicYearResource($y))->resolve($request))->values()->all(),
        );
    }

    public function store(Request $request, AnneeScolaireService $service): JsonResponse
    {
        $actor = ApiMapper::requirePermission($request->user(), 'gerer annees scolaires');

        $validated = $request->validate([
            'label' => ['required', 'string', 'max:50', 'unique:annees_scolaires,libelle'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after:starts_on'],
        ]);

        $start = Carbon::parse($validated['starts_on']);
        $end = Carbon::parse($validated['ends_on']);

        $year = DB::transaction(function () use ($service, $validated, $start, $end, $actor): AnneeScolaire {
            $created = $service->creer($validated['label'], $start, $end, $actor);

            // Créer automatiquement les 3 trimestres par défaut répartis sur l'année
            $totalDays = max(3, (int) $start->diffInDays($end));
            $chunk = (int) floor($totalDays / 3);

            $t1Start = $start->copy();
            $t1End = $start->copy()->addDays($chunk);
            $t2Start = $t1End->copy()->addDay();
            $t2End = $t1End->copy()->addDays($chunk);
            $t3Start = $t2End->copy()->addDay();
            $t3End = $end->copy();

            foreach ([
                [1, 'Trimestre 1', $t1Start, $t1End],
                [2, 'Trimestre 2', $t2Start, $t2End],
                [3, 'Trimestre 3', $t3Start, $t3End],
            ] as [$ordre, $nom, $dDebut, $dFin]) {
                Periode::query()->create([
                    'annee_scolaire_id' => $created->id,
                    'nom' => $nom,
                    'ordre' => $ordre,
                    'date_debut' => $dDebut->toDateString(),
                    'date_fin' => $dFin->toDateString(),
                    'statut' => Periode::STATUT_PLANIFIEE,
                ]);
            }

            return $created->load('periodes');
        });

        return ApiResponse::success(new AcademicYearResource($year), 201);
    }

    public function activate(Request $request, int $id, AnneeScolaireService $service): JsonResponse
    {
        $actor = ApiMapper::requirePermission($request->user(), 'gerer annees scolaires');
        $year = AnneeScolaire::query()->findOrFail($id);

        $activated = $service->activer($year, $actor)->load('periodes');

        return ApiResponse::success(new AcademicYearResource($activated));
    }

    public function cloneStructure(Request $request, int $id): JsonResponse
    {
        ApiMapper::requirePermission($request->user(), 'gerer annees scolaires');

        $targetYear = AnneeScolaire::query()->findOrFail($id);

        $validated = $request->validate([
            'source_academic_year_id' => ['required', 'integer', 'exists:annees_scolaires,id'],
            'copy_teaching_assignments' => ['sometimes', 'boolean'],
        ]);

        if ((int) $validated['source_academic_year_id'] === $targetYear->id) {
            throw new ApiException('CONFLICT', "L'année source et l'année cible doivent être différentes.", 409);
        }

        $copyAssignments = (bool) ($validated['copy_teaching_assignments'] ?? false);

        DB::transaction(function () use ($targetYear, $validated, $copyAssignments): void {
            $sourceClasses = Classe::query()
                ->where('annee_scolaire_id', (int) $validated['source_academic_year_id'])
                ->with(['matieresClasses', 'affectations'])
                ->get();

            foreach ($sourceClasses as $srcClass) {
                $newClass = Classe::query()->firstOrCreate(
                    [
                        'annee_scolaire_id' => $targetYear->id,
                        'nom' => $srcClass->nom,
                    ],
                    [
                        'niveau_id' => $srcClass->niveau_id,
                    ],
                );

                foreach ($srcClass->matieresClasses as $mc) {
                    MatiereClasse::query()->updateOrCreate(
                        [
                            'classe_id' => $newClass->id,
                            'matiere_id' => $mc->matiere_id,
                        ],
                        [
                            'coefficient' => $mc->coefficient,
                        ],
                    );
                }

                if ($copyAssignments) {
                    foreach ($srcClass->affectations as $aff) {
                        AffectationEnseignant::query()->firstOrCreate([
                            'enseignant_id' => $aff->enseignant_id,
                            'classe_id' => $newClass->id,
                            'matiere_id' => $aff->matiere_id,
                        ]);
                    }
                }
            }
        });

        return ApiResponse::success(new AcademicYearResource($targetYear->load('periodes')));
    }

    public function promotionPreview(Request $request, int $id): JsonResponse
    {
        ApiMapper::requirePermission($request->user(), 'gerer inscriptions');

        $year = AnneeScolaire::query()->findOrFail($id);
        $inscriptions = Inscription::query()
            ->where('annee_scolaire_id', $year->id)
            ->with(['eleve', 'classe.niveau.niveauSuivant'])
            ->get();

        $summary = ['promoted' => 0, 'repeated' => 0, 'graduated' => 0, 'left' => 0];
        $items = [];

        foreach ($inscriptions as $insc) {
            if ($insc->eleve === null || $insc->classe === null) {
                continue;
            }

            $niveau = $insc->classe->niveau;
            $nextLevel = $niveau?->niveauSuivant;

            if (in_array($insc->statut, [Inscription::STATUT_INACTIVE, Inscription::STATUT_TRANSFEREE], true)) {
                $proposedOutcome = 'left';
                $proposedLevel = null;
                $needsAttention = true;
            } elseif ($nextLevel === null) {
                $proposedOutcome = 'graduated';
                $proposedLevel = null;
                $needsAttention = false;
            } else {
                $proposedOutcome = 'promoted';
                $proposedLevel = $nextLevel;
                $needsAttention = false;
            }

            $summary[$proposedOutcome]++;

            $items[] = [
                'enrollment_id' => (int) $insc->id,
                'student' => (new StudentRefResource($insc->eleve))->resolve($request),
                'from_classroom' => [
                    'id' => (int) $insc->classe->id,
                    'name' => $insc->classe->nom,
                ],
                'enrollment_status' => ApiMapper::enrollmentStatusToApi($insc->statut),
                'proposed_outcome' => $proposedOutcome,
                'proposed_level' => $proposedLevel !== null ? (new LevelResource($proposedLevel))->resolve($request) : null,
                'needs_attention' => $needsAttention,
            ];
        }

        return ApiResponse::success([
            'from_year' => [
                'id' => (int) $year->id,
                'label' => $year->libelle,
            ],
            'items' => $items,
            'summary' => $summary,
        ]);
    }

    public function promotionApply(Request $request, int $id): JsonResponse
    {
        $actor = ApiMapper::requirePermission($request->user(), 'gerer inscriptions');

        $fromYear = AnneeScolaire::query()->findOrFail($id);

        $validated = $request->validate([
            'to_academic_year_id' => ['required', 'integer', 'exists:annees_scolaires,id'],
            'decisions' => ['required', 'array', 'min:1'],
            'decisions.*.enrollment_id' => ['required', 'integer', 'exists:inscriptions,id'],
            'decisions.*.outcome' => ['required', 'in:promoted,repeated,graduated,left'],
            'decisions.*.target_classroom_id' => ['nullable', 'integer', 'exists:classes,id'],
        ]);

        $toYearId = (int) $validated['to_academic_year_id'];
        if ($toYearId === $fromYear->id) {
            throw new ApiException('CONFLICT', "L'année de destination doit être différente de l'année d'origine.", 409);
        }

        $summary = ['promoted' => 0, 'repeated' => 0, 'graduated' => 0, 'left' => 0];
        $createdEnrollments = 0;

        DB::transaction(function () use ($fromYear, $toYearId, $validated, $actor, &$summary, &$createdEnrollments): void {
            foreach ($validated['decisions'] as $decision) {
                $enrollment = Inscription::query()
                    ->where('annee_scolaire_id', $fromYear->id)
                    ->findOrFail((int) $decision['enrollment_id']);

                $outcome = $decision['outcome'];
                $summary[$outcome]++;

                $enrollment->update([
                    'resultat' => $outcome,
                    'statut' => Inscription::STATUT_CLOTUREE,
                    'statut_modifie_le' => now(),
                    'statut_modifie_par' => $actor->id,
                ]);

                $targetClassroomId = $decision['target_classroom_id'] ?? null;
                if (in_array($outcome, ['promoted', 'repeated'], true) && $targetClassroomId !== null) {
                    $targetClass = Classe::query()
                        ->where('annee_scolaire_id', $toYearId)
                        ->findOrFail((int) $targetClassroomId);

                    $exists = Inscription::query()
                        ->where('eleve_id', $enrollment->eleve_id)
                        ->where('annee_scolaire_id', $toYearId)
                        ->exists();

                    if (! $exists) {
                        Inscription::query()->create([
                            'eleve_id' => $enrollment->eleve_id,
                            'annee_scolaire_id' => $toYearId,
                            'classe_id' => $targetClass->id,
                            'statut' => Inscription::STATUT_ACTIVE,
                        ]);
                        $createdEnrollments++;
                    }
                }
            }
        });

        return ApiResponse::success([
            'created_enrollments' => $createdEnrollments,
            'summary' => $summary,
        ]);
    }
}
