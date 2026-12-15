<?php

namespace App\Http\Resources;

use App\Models\Classe;
use App\Models\MatiereClasse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Classe
 */
class ClassroomResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $subjects = $this->relationLoaded('matieresClasses')
            ? $this->matieresClasses
                ->filter(fn (MatiereClasse $mc): bool => $mc->matiere !== null)
                ->map(fn (MatiereClasse $mc): array => [
                    'subject' => (new SubjectResource($mc->matiere))->resolve($request),
                    'coefficient' => (float) $mc->coefficient,
                ])
                ->values()
                ->all()
            : [];

        return [
            'id' => (int) $this->id,
            'name' => $this->nom,
            'academic_year_id' => (int) $this->annee_scolaire_id,
            'level' => $this->niveau ? (new LevelResource($this->niveau))->resolve($request) : null,
            'students_count' => isset($this->inscriptions_actives_count)
                ? (int) $this->inscriptions_actives_count
                : (int) $this->inscriptions()->actives()->count(),
            'subjects' => $subjects,
        ];
    }
}
