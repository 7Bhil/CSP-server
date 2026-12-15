<?php

namespace App\Http\Resources;

use App\Models\AffectationEnseignant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AffectationEnseignant
 */
class TeachingAssignmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'teacher' => $this->enseignant ? (new UserRefResource($this->enseignant))->resolve($request) : null,
            'classroom' => $this->classe ? (new ClassroomRefResource($this->classe))->resolve($request) : null,
            'subject' => $this->matiere ? (new SubjectResource($this->matiere))->resolve($request) : null,
        ];
    }
}
