<?php

namespace App\Http\Resources;

use App\Models\Classe;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Classe
 */
class ClassroomRefResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'name' => $this->nom,
            'academic_year_id' => (int) $this->annee_scolaire_id,
            'level' => $this->niveau ? (new LevelResource($this->niveau))->resolve($request) : null,
        ];
    }
}
