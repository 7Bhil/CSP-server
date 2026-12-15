<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\EnrollmentResource;
use App\Http\Resources\PeriodResource;
use App\Http\Resources\StudentRefResource;
use App\Http\Resources\StudentResource;
use App\Http\Resources\SubjectResource;
use App\Models\AnneeScolaire;
use App\Models\ConsultationNoteParent;
use App\Models\Eleve;
use App\Models\Evaluation;
use App\Models\Inscription;
use App\Models\MatiereClasse;
use App\Models\Note;
use App\Models\Periode;
use App\Models\TuteurLegal;
use App\Models\Utilisateur;
use App\Services\TuteurLegalService;
use App\Support\ApiDate;
use App\Support\ApiException;
use App\Support\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ParentPortalController extends Controller
{
    public function myChildren(Request $request): JsonResponse
    {
        /** @var Utilisateur $user */
        $user = $request->user();

        $eleves = $user->eleves()
            ->with(['inscriptions.anneeScolaire', 'inscriptions.classe.niveau'])
            ->get();

        $activeYearId = AnneeScolaire::query()->active()->value('id');

        $children = [];
        foreach ($eleves as $eleve) {
            $inscriptions = $eleve->inscriptions->sortByDesc('id')->values();
            $currentEnrollment = $activeYearId !== null
                ? ($inscriptions->firstWhere('annee_scolaire_id', $activeYearId) ?? $inscriptions->first())
                : $inscriptions->first();

            if ($currentEnrollment === null) {
                continue;
            }

            $consultation = ConsultationNoteParent::query()
                ->where('utilisateur_id', $user->id)
                ->where('eleve_id', $eleve->id)
                ->first();

            $unreadCount = Note::query()
                ->where('inscription_id', $currentEnrollment->id)
                ->whereHas('evaluation', function ($q) use ($consultation): void {
                    $q->where('statut', Evaluation::STATUT_CONFIRMEE);
                    if ($consultation?->derniere_consultation_le !== null) {
                        $q->where('confirme_le', '>', $consultation->derniere_consultation_le);
                    }
                })
                ->count();

            $availableYears = $inscriptions
                ->map(fn (Inscription $i): ?array => $i->anneeScolaire !== null ? [
                    'id' => (int) $i->anneeScolaire->id,
                    'label' => $i->anneeScolaire->libelle,
                ] : null)
                ->filter()
                ->unique('id')
                ->values()
                ->all();

            $children[] = [
                'student' => (new StudentResource($eleve))->resolve($request),
                'enrollment' => (new EnrollmentResource($currentEnrollment))->resolve($request),
                'unread_count' => $unreadCount,
                'available_years' => $availableYears,
            ];
        }

        return ApiResponse::success($children);
    }

    public function childGrades(Request $request, int $studentId): JsonResponse
    {
        /** @var Utilisateur $user */
        $user = $request->user();
        $eleve = Eleve::query()->findOrFail($studentId);

        if ($user->apiRole() !== 'admin') {
            $isLinked = TuteurLegal::query()
                ->where('utilisateur_id', $user->id)
                ->where('eleve_id', $eleve->id)
                ->exists();

            if (! $isLinked) {
                throw new AuthorizationException("Vous n'êtes pas autorisé à consulter les notes de cet élève.");
            }
        }

        $yearId = $request->filled('academic_year_id')
            ? (int) $request->query('academic_year_id')
            : AnneeScolaire::query()->active()->value('id');

        $period = null;
        if ($request->filled('period_id')) {
            $period = Periode::query()->findOrFail((int) $request->query('period_id'));
            $yearId = $period->annee_scolaire_id;
        }

        $enrollment = Inscription::query()
            ->where('eleve_id', $eleve->id)
            ->when($yearId !== null, fn ($q) => $q->where('annee_scolaire_id', $yearId))
            ->latest('id')
            ->first();

        if ($enrollment === null) {
            throw new ApiException('NOT_FOUND', "Aucune inscription trouvée pour cet élève sur l'année demandée.", 404);
        }

        if ($period === null) {
            $period = Periode::query()
                ->where('annee_scolaire_id', $enrollment->annee_scolaire_id)
                ->where('statut', Periode::STATUT_ACTIVE)
                ->orderBy('ordre')
                ->first()
                ?? Periode::query()
                    ->where('annee_scolaire_id', $enrollment->annee_scolaire_id)
                    ->orderBy('ordre')
                    ->first();
        }

        if ($period === null) {
            throw new ApiException('NOT_FOUND', 'Aucune période définie pour cette année scolaire.', 404);
        }

        $consultation = ConsultationNoteParent::query()
            ->where('utilisateur_id', $user->id)
            ->where('eleve_id', $eleve->id)
            ->first();

        $matieresClasses = MatiereClasse::query()
            ->where('classe_id', $enrollment->classe_id)
            ->with('matiere')
            ->get()
            ->filter(fn (MatiereClasse $mc): bool => $mc->matiere !== null)
            ->sortBy(fn (MatiereClasse $mc): string => mb_strtolower($mc->matiere->nom))
            ->values();

        // Seules les évaluations CONFIRMÉES sont visibles aux parents
        $confirmedNotes = Note::query()
            ->where('inscription_id', $enrollment->id)
            ->whereHas('evaluation', function ($q) use ($period): void {
                $q->where('periode_id', $period->id)
                    ->where('statut', Evaluation::STATUT_CONFIRMEE);
            })
            ->with('evaluation')
            ->get()
            ->groupBy(fn (Note $n): int => (int) $n->evaluation->matiere_id);

        $subjectsPayload = [];
        $weightedSum = 0.0;
        $coeffSum = 0.0;

        foreach ($matieresClasses as $mc) {
            $notesForSubject = ($confirmedNotes->get($mc->matiere_id) ?? collect())
                ->sortBy(fn (Note $n) => $n->evaluation->date_evaluation)
                ->values();

            $numericValues = $notesForSubject
                ->filter(fn (Note $n): bool => ! $n->est_absent && $n->valeur !== null)
                ->map(fn (Note $n): float => (float) $n->valeur);

            $average = $numericValues->isNotEmpty()
                ? round((float) $numericValues->avg(), 2)
                : null;

            $coeff = (float) $mc->coefficient;
            if ($average !== null && $coeff > 0) {
                $weightedSum += $average * $coeff;
                $coeffSum += $coeff;
            }

            $gradesItems = $notesForSubject->map(function (Note $n) use ($consultation): array {
                $eval = $n->evaluation;
                $isNew = $consultation?->derniere_consultation_le === null
                    || ($eval->confirme_le !== null && $eval->confirme_le->greaterThan($consultation->derniere_consultation_le));

                return [
                    'assessment_id' => (int) $eval->id,
                    'type' => $eval->type,
                    'title' => $eval->titre,
                    'date' => ApiDate::toDateString($eval->date_evaluation),
                    'value' => $n->valeur !== null ? (float) $n->valeur : null,
                    'is_absent' => (bool) $n->est_absent,
                    'max' => 20,
                    'is_new' => $isNew,
                ];
            })->all();

            $subjectsPayload[] = [
                'subject' => (new SubjectResource($mc->matiere))->resolve($request),
                'coefficient' => $coeff,
                'average' => $average,
                'grades' => $gradesItems,
            ];
        }

        $overallAverage = $coeffSum > 0 ? round($weightedSum / $coeffSum, 2) : null;

        return ApiResponse::success([
            'student' => (new StudentRefResource($eleve))->resolve($request),
            'period' => (new PeriodResource($period))->resolve($request),
            'subjects' => $subjectsPayload,
            'overall_average' => $overallAverage,
            'is_provisional' => $period->statut !== Periode::STATUT_CLOTUREE,
        ]);
    }

    public function markSeen(Request $request, int $studentId, TuteurLegalService $service): Response
    {
        /** @var Utilisateur $user */
        $user = $request->user();
        $eleve = Eleve::query()->findOrFail($studentId);

        $service->enregistrerConsultationNotes($user, $eleve);

        return response()->noContent();
    }
}
