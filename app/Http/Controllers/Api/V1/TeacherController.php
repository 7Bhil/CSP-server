<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ClassroomRefResource;
use App\Http\Resources\PeriodResource;
use App\Http\Resources\SubjectResource;
use App\Models\AffectationEnseignant;
use App\Models\AnneeScolaire;
use App\Models\Evaluation;
use App\Models\Inscription;
use App\Models\Periode;
use App\Models\Utilisateur;
use App\Support\ApiException;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TeacherController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        /** @var Utilisateur $user */
        $user = $request->user();

        $activeYear = AnneeScolaire::query()->active()->first()
            ?? AnneeScolaire::query()->orderByDesc('date_debut')->first();

        if ($activeYear === null) {
            throw new ApiException('YEAR_NOT_ACTIVE', 'Aucune année scolaire active trouvée.', 409);
        }

        $currentPeriod = Periode::query()
            ->where('annee_scolaire_id', $activeYear->id)
            ->where('statut', Periode::STATUT_ACTIVE)
            ->orderBy('ordre')
            ->first()
            ?? Periode::query()
                ->where('annee_scolaire_id', $activeYear->id)
                ->orderBy('ordre')
                ->first();

        $assignments = AffectationEnseignant::query()
            ->where('enseignant_id', $user->id)
            ->whereHas('classe', fn ($q) => $q->where('annee_scolaire_id', $activeYear->id))
            ->with(['classe.niveau', 'matiere'])
            ->get();

        $formatted = $assignments->map(function (AffectationEnseignant $aff) use ($currentPeriod, $user, $request): array {
            $studentsCount = Inscription::query()
                ->where('classe_id', $aff->classe_id)
                ->where('statut', Inscription::STATUT_ACTIVE)
                ->count();

            $evalQuery = Evaluation::query()
                ->where('classe_id', $aff->classe_id)
                ->where('matiere_id', $aff->matiere_id)
                ->where('enseignant_id', $user->id);

            if ($currentPeriod !== null) {
                $evalQuery->where('periode_id', $currentPeriod->id);
            }

            $evals = $evalQuery->get(['statut']);

            return [
                'id' => (int) $aff->id,
                'classroom' => $aff->classe ? (new ClassroomRefResource($aff->classe))->resolve($request) : null,
                'subject' => $aff->matiere ? (new SubjectResource($aff->matiere))->resolve($request) : null,
                'students_count' => $studentsCount,
                'assessments' => [
                    'draft' => $evals->where('statut', Evaluation::STATUT_BROUILLON)->count(),
                    'submitted' => $evals->where('statut', Evaluation::STATUT_SOUMISE)->count(),
                    'confirmed' => $evals->where('statut', Evaluation::STATUT_CONFIRMEE)->count(),
                ],
            ];
        })->values()->all();

        return ApiResponse::success([
            'academic_year' => [
                'id' => (int) $activeYear->id,
                'label' => $activeYear->libelle,
            ],
            'current_period' => $currentPeriod !== null ? (new PeriodResource($currentPeriod))->resolve($request) : null,
            'assignments' => $formatted,
        ]);
    }
}
