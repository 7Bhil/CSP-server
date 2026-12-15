<?php

namespace App\Http\Resources;

use App\Models\Eleve;
use App\Models\Inscription;
use App\Models\TuteurLegal;
use App\Support\ApiMapper;
use Illuminate\Http\Request;

/**
 * @mixin Eleve
 */
class StudentDetailResource extends StudentResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $base = parent::toArray($request);

        $guardians = ($this->relationLoaded('tuteursLegaux') ? $this->tuteursLegaux : $this->tuteursLegaux()->with('utilisateur')->get())
            ->filter(fn (TuteurLegal $t): bool => $t->utilisateur !== null)
            ->map(fn (TuteurLegal $t): array => [
                'user' => [
                    'id' => (int) $t->utilisateur->id,
                    'first_name' => $t->utilisateur->prenom,
                    'last_name' => $t->utilisateur->nom,
                    'phone' => $t->utilisateur->telephone,
                    'email' => $t->utilisateur->email,
                ],
                'relationship' => ApiMapper::guardianRelationshipToApi($t->lien_parente),
            ])
            ->values()
            ->all();

        $enrollments = ($this->relationLoaded('inscriptions') ? $this->inscriptions : $this->inscriptions()->with(['anneeScolaire', 'classe.niveau'])->get())
            ->sortByDesc('id')
            ->map(fn (Inscription $insc): array => (new EnrollmentResource($insc))->resolve($request))
            ->values()
            ->all();

        return array_merge($base, [
            'guardians' => $guardians,
            'enrollments' => $enrollments,
        ]);
    }
}
