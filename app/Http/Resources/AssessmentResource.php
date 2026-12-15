<?php

namespace App\Http\Resources;

use App\Models\Evaluation;
use App\Models\Inscription;
use App\Support\ApiDate;
use App\Support\ApiMapper;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Evaluation
 */
class AssessmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $expected = Inscription::query()
            ->where('classe_id', $this->classe_id)
            ->where('statut', Inscription::STATUT_ACTIVE)
            ->count();

        $activeIds = Inscription::query()
            ->where('classe_id', $this->classe_id)
            ->where('statut', Inscription::STATUT_ACTIVE)
            ->pluck('id');

        $notes = $this->relationLoaded('notes') ? $this->notes : $this->notes()->get();
        $filled = $notes
            ->whereIn('inscription_id', $activeIds)
            ->filter(fn ($n): bool => $n->est_absent || $n->valeur !== null)
            ->count();

        return [
            'id' => (int) $this->id,
            'classroom' => $this->classe ? [
                'id' => (int) $this->classe->id,
                'name' => $this->classe->nom,
            ] : null,
            'subject' => $this->matiere ? (new SubjectResource($this->matiere))->resolve($request) : null,
            'period' => $this->periode ? [
                'id' => (int) $this->periode->id,
                'name' => $this->periode->nom,
                'order' => (int) $this->periode->ordre,
            ] : null,
            'teacher' => $this->enseignant ? (new UserRefResource($this->enseignant))->resolve($request) : null,
            'type' => $this->type,
            'title' => $this->titre,
            'date' => ApiDate::toDateString($this->date_evaluation),
            'status' => ApiMapper::assessmentStatusToApi($this->statut),
            'submitted_at' => ApiDate::toDateTimeString($this->soumis_le),
            'confirmed_at' => ApiDate::toDateTimeString($this->confirme_le),
            'version' => (int) $this->version,
            'progress' => [
                'filled' => $filled,
                'expected' => $expected,
            ],
        ];
    }
}
