<?php

namespace App\Http\Resources;

use App\Models\AnneeScolaire;
use App\Support\ApiDate;
use App\Support\ApiMapper;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AnneeScolaire
 */
class AcademicYearResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $periodes = $this->relationLoaded('periodes') ? $this->periodes : $this->periodes()->get();

        return [
            'id' => (int) $this->id,
            'label' => $this->libelle,
            'starts_on' => ApiDate::toDateString($this->date_debut),
            'ends_on' => ApiDate::toDateString($this->date_fin),
            'status' => ApiMapper::yearStatusToApi($this->statut),
            'periods' => $periodes->map(
                fn ($p): array => (new PeriodResource($p))->resolve($request),
            )->values()->all(),
        ];
    }
}
