<?php

namespace App\Http\Resources;

use App\Models\Inscription;
use App\Support\ApiDate;
use App\Support\ApiMapper;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Inscription
 */
class EnrollmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'student_id' => (int) $this->eleve_id,
            'academic_year' => $this->anneeScolaire ? [
                'id' => (int) $this->anneeScolaire->id,
                'label' => $this->anneeScolaire->libelle,
            ] : null,
            'classroom' => $this->classe ? (new ClassroomRefResource($this->classe))->resolve($request) : null,
            'status' => ApiMapper::enrollmentStatusToApi($this->statut),
            'outcome' => $this->resultat,
            'inactive_reason' => $this->motif_inactivite,
            'status_changed_at' => ApiDate::toDateTimeString($this->statut_modifie_le),
        ];
    }
}
