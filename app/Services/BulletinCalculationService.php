<?php

namespace App\Services;

use App\Http\Resources\PeriodResource;
use App\Http\Resources\StudentRefResource;
use App\Http\Resources\SubjectResource;
use App\Models\Classe;
use App\Models\ConsultationNoteParent;
use App\Models\Evaluation;
use App\Models\Inscription;
use App\Models\MatiereClasse;
use App\Models\Note;
use App\Models\Periode;
use App\Support\ApiDate;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class BulletinCalculationService
{
    /**
     * Calcule le bulletin détaillé d'une inscription pour une période donnée,
     * incluant le rang de l'élève et les statistiques de la classe (moyenne, min, max).
     *
     * @return array<string, mixed>
     */
    public function buildForEnrollment(
        Inscription $enrollment,
        Periode $period,
        Request $request,
        ?ConsultationNoteParent $consultation = null,
    ): array {
        $enrollment->loadMissing(['eleve', 'classe', 'anneeScolaire']);

        $allBulletins = $this->computeClassBulletins($enrollment->classe, $period, $request, [
            $enrollment->eleve_id => $consultation,
        ]);

        foreach ($allBulletins as $bulletin) {
            if ($bulletin['student']['id'] === (int) $enrollment->eleve_id) {
                return $bulletin;
            }
        }

        // Fallback si l'inscription n'était pas active (ex: ancien élève)
        return $this->computeSingleBulletin($enrollment, $period, $request, $consultation, [
            'rank' => null,
            'total_students' => 0,
            'ranked_students' => 0,
            'class_average' => null,
            'highest_average' => null,
            'lowest_average' => null,
        ]);
    }

    /**
     * Calcule les bulletins de tous les élèves actifs d'une classe pour une période donnée,
     * avec rang et statistiques de classe partagées.
     *
     * @param  array<int, ConsultationNoteParent|null>  $consultationsByStudentId
     * @return list<array<string, mixed>>
     */
    public function computeClassBulletins(
        Classe $classe,
        Periode $period,
        Request $request,
        array $consultationsByStudentId = [],
    ): array {
        $classe->loadMissing('anneeScolaire');

        $enrollments = Inscription::query()
            ->where('classe_id', $classe->id)
            ->where('statut', Inscription::STATUT_ACTIVE)
            ->with(['eleve', 'classe', 'anneeScolaire'])
            ->get()
            ->filter(fn (Inscription $i): bool => $i->eleve !== null)
            ->sortBy(fn (Inscription $i): string => mb_strtolower($i->eleve->nom.' '.$i->eleve->prenom))
            ->values();

        if ($enrollments->isEmpty()) {
            return [];
        }

        $matieresClasses = MatiereClasse::query()
            ->where('classe_id', $classe->id)
            ->with('matiere')
            ->get()
            ->filter(fn (MatiereClasse $mc): bool => $mc->matiere !== null)
            ->sortBy(fn (MatiereClasse $mc): string => mb_strtolower($mc->matiere->nom))
            ->values();

        $enrollmentIds = $enrollments->pluck('id');

        $confirmedNotesByEnrollment = Note::query()
            ->whereIn('inscription_id', $enrollmentIds)
            ->whereHas('evaluation', function ($q) use ($period): void {
                $q->where('periode_id', $period->id)
                    ->where('statut', Evaluation::STATUT_CONFIRMEE);
            })
            ->with('evaluation')
            ->get()
            ->groupBy('inscription_id');

        // 1ère passe : calculer les matières et moyenne générale de chaque élève
        $rawItems = [];
        $validAverages = [];

        foreach ($enrollments as $insc) {
            $notesForStudent = ($confirmedNotesByEnrollment->get($insc->id) ?? collect())
                ->groupBy(fn (Note $n): int => (int) $n->evaluation->matiere_id);

            $consultation = $consultationsByStudentId[$insc->eleve_id] ?? null;

            [$subjectsPayload, $overallAverage] = $this->computeSubjectsAndOverall(
                $matieresClasses,
                $notesForStudent,
                $request,
                $consultation,
            );

            if ($overallAverage !== null) {
                $validAverages[] = $overallAverage;
            }

            $rawItems[] = [
                'enrollment' => $insc,
                'subjects' => $subjectsPayload,
                'overall_average' => $overallAverage,
            ];
        }

        // Calcul des statistiques de classe
        $totalStudents = count($rawItems);
        $rankedStudents = count($validAverages);
        $classAverage = $rankedStudents > 0 ? round(array_sum($validAverages) / $rankedStudents, 2) : null;
        $highestAverage = $rankedStudents > 0 ? max($validAverages) : null;
        $lowestAverage = $rankedStudents > 0 ? min($validAverages) : null;

        // 2ème passe : attribuer le rang exact (ex-aequo inclus) et construire la réponse finale
        $periodData = (new PeriodResource($period))->resolve($request);
        $isProvisional = $period->statut !== Periode::STATUT_CLOTUREE;

        $results = [];
        foreach ($rawItems as $item) {
            /** @var Inscription $insc */
            $insc = $item['enrollment'];
            $avg = $item['overall_average'];

            $rank = null;
            if ($avg !== null) {
                $strictlyHigher = 0;
                foreach ($validAverages as $other) {
                    if ($other > $avg) {
                        $strictlyHigher++;
                    }
                }
                $rank = $strictlyHigher + 1;
            }

            $results[] = [
                'student' => (new StudentRefResource($insc->eleve))->resolve($request),
                'classroom_name' => $classe->nom,
                'academic_year_label' => $classe->anneeScolaire?->libelle ?? '',
                'period' => $periodData,
                'subjects' => $item['subjects'],
                'overall_average' => $avg,
                'is_provisional' => $isProvisional,
                'class_stats' => [
                    'rank' => $rank,
                    'total_students' => $totalStudents,
                    'ranked_students' => $rankedStudents,
                    'class_average' => $classAverage,
                    'highest_average' => $highestAverage,
                    'lowest_average' => $lowestAverage,
                ],
            ];
        }

        return $results;
    }

    /**
     * @param  array<string, mixed>  $classStats
     * @return array<string, mixed>
     */
    private function computeSingleBulletin(
        Inscription $enrollment,
        Periode $period,
        Request $request,
        ?ConsultationNoteParent $consultation,
        array $classStats,
    ): array {
        $matieresClasses = MatiereClasse::query()
            ->where('classe_id', $enrollment->classe_id)
            ->with('matiere')
            ->get()
            ->filter(fn (MatiereClasse $mc): bool => $mc->matiere !== null)
            ->sortBy(fn (MatiereClasse $mc): string => mb_strtolower($mc->matiere->nom))
            ->values();

        $confirmedNotes = Note::query()
            ->where('inscription_id', $enrollment->id)
            ->whereHas('evaluation', function ($q) use ($period): void {
                $q->where('periode_id', $period->id)
                    ->where('statut', Evaluation::STATUT_CONFIRMEE);
            })
            ->with('evaluation')
            ->get()
            ->groupBy(fn (Note $n): int => (int) $n->evaluation->matiere_id);

        [$subjectsPayload, $overallAverage] = $this->computeSubjectsAndOverall(
            $matieresClasses,
            $confirmedNotes,
            $request,
            $consultation,
        );

        return [
            'student' => (new StudentRefResource($enrollment->eleve))->resolve($request),
            'classroom_name' => $enrollment->classe?->nom ?? '',
            'academic_year_label' => $enrollment->anneeScolaire?->libelle ?? '',
            'period' => (new PeriodResource($period))->resolve($request),
            'subjects' => $subjectsPayload,
            'overall_average' => $overallAverage,
            'is_provisional' => $period->statut !== Periode::STATUT_CLOTUREE,
            'class_stats' => $classStats,
        ];
    }

    /**
     * @param  Collection<int, MatiereClasse>  $matieresClasses
     * @param  Collection<int, Collection<int, Note>>  $notesBySubject
     * @return array{0: list<array<string, mixed>>, 1: float|null}
     */
    private function computeSubjectsAndOverall(
        $matieresClasses,
        $notesBySubject,
        Request $request,
        ?ConsultationNoteParent $consultation,
    ): array {
        $subjectsPayload = [];
        $weightedSum = 0.0;
        $coeffSum = 0.0;

        foreach ($matieresClasses as $mc) {
            $notesForSubject = ($notesBySubject->get($mc->matiere_id) ?? collect())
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

        return [$subjectsPayload, $overallAverage];
    }
}
