<?php

namespace App\Http\Resources;

use App\Models\Evaluation;
use App\Models\Inscription;
use App\Models\Note;
use App\Support\ApiMapper;
use Illuminate\Http\Request;

/**
 * @mixin Evaluation
 */
class AssessmentDetailResource extends AssessmentResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $base = parent::toArray($request);

        $notesByEnrollment = ($this->relationLoaded('notes') ? $this->notes : $this->notes()->get())
            ->keyBy('inscription_id');

        $enrollments = Inscription::query()
            ->where('classe_id', $this->classe_id)
            ->with('eleve')
            ->get()
            ->filter(fn (Inscription $i): bool => $i->eleve !== null)
            ->sortBy(fn (Inscription $i): string => mb_strtolower($i->eleve->nom.' '.$i->eleve->prenom))
            ->values();

        $rows = $enrollments->map(function (Inscription $insc) use ($notesByEnrollment, $request): array {
            /** @var Note|null $note */
            $note = $notesByEnrollment->get($insc->id);

            return [
                'enrollment_id' => (int) $insc->id,
                'student' => (new StudentRefResource($insc->eleve))->resolve($request),
                'enrollment_status' => ApiMapper::enrollmentStatusToApi($insc->statut),
                'grade' => $note !== null ? [
                    'value' => $note->valeur !== null ? (float) $note->valeur : null,
                    'is_absent' => (bool) $note->est_absent,
                    'comment' => $note->commentaire,
                    'needs_review' => (bool) $note->necessite_verification,
                ] : null,
            ];
        })->all();

        return array_merge($base, [
            'rows' => $rows,
        ]);
    }
}
