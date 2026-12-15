<?php

namespace App\Http\Resources;

use App\Models\Periode;
use App\Support\ApiDate;
use App\Support\ApiMapper;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Periode
 */
class PeriodResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'academic_year_id' => (int) $this->annee_scolaire_id,
            'name' => $this->nom,
            'order' => (int) $this->ordre,
            'starts_on' => ApiDate::toDateString($this->date_debut),
            'ends_on' => ApiDate::toDateString($this->date_fin),
            'status' => ApiMapper::periodStatusToApi($this->statut),
        ];
    }
}
