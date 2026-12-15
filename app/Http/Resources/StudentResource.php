<?php

namespace App\Http\Resources;

use App\Models\AnneeScolaire;
use App\Models\Eleve;
use App\Models\Inscription;
use App\Support\ApiDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Eleve
 */
class StudentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $base = (new StudentRefResource($this->resource))->resolve($request);
        $currentEnrollment = $this->resolveCurrentEnrollment();

        $status = 'former';
        if ($currentEnrollment !== null) {
            $status = $currentEnrollment->statut === Inscription::STATUT_ACTIVE ? 'active' : 'inactive';
        } elseif ($this->inscriptions()->exists()) {
            $latest = $this->inscriptions()->latest('id')->first();
            $status = $latest?->statut === Inscription::STATUT_ACTIVE ? 'active' : 'former';
        } else {
            $status = 'inactive';
        }

        return array_merge($base, [
            'birth_date' => ApiDate::toDateString($this->date_naissance),
            'sex' => $this->sexe,
            'status' => $status,
            'current_enrollment' => $currentEnrollment !== null
                ? (new EnrollmentResource($currentEnrollment))->resolve($request)
                : null,
        ]);
    }

    protected function resolveCurrentEnrollment(): ?Inscription
    {
        $activeYearId = AnneeScolaire::query()->active()->value('id');
        $inscriptions = $this->relationLoaded('inscriptions')
            ? $this->inscriptions
            : $this->inscriptions()->with(['anneeScolaire', 'classe.niveau'])->get();

        if ($activeYearId !== null) {
            $inActiveYear = $inscriptions->firstWhere('annee_scolaire_id', $activeYearId);
            if ($inActiveYear !== null) {
                return $inActiveYear;
            }
        }

        return $inscriptions->sortByDesc('id')->first();
    }
}
