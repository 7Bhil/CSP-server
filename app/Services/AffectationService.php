<?php

namespace App\Services;

use App\Models\AffectationEnseignant;
use App\Models\Classe;
use App\Models\Matiere;
use App\Models\MatiereClasse;
use App\Models\Utilisateur;
use DomainException;
use Illuminate\Support\Facades\DB;

class AffectationService
{
    /**
     * Associe une matière à une classe avec un coefficient strictement positif.
     */
    public function associerMatiereAClasse(Classe $classe, Matiere $matiere, float $coefficient): MatiereClasse
    {
        if ($coefficient <= 0) {
            throw new DomainException('Le coefficient de la matière doit être strictement positif.');
        }

        return DB::transaction(function () use ($classe, $matiere, $coefficient): MatiereClasse {
            return MatiereClasse::query()->updateOrCreate(
                [
                    'classe_id' => $classe->getKey(),
                    'matiere_id' => $matiere->getKey(),
                ],
                [
                    'coefficient' => $coefficient,
                ]
            );
        });
    }

    /**
     * Affecte un enseignant à une classe et une matière après vérification du rôle Spatie et de l'association classe-matière.
     */
    public function affecterEnseignant(Utilisateur $enseignant, Classe $classe, Matiere $matiere): AffectationEnseignant
    {
        if (! $enseignant->hasRole('Enseignant')) {
            throw new DomainException("L'utilisateur doit posséder le rôle Enseignant.");
        }

        $matiereAssociee = MatiereClasse::query()
            ->where('classe_id', $classe->getKey())
            ->where('matiere_id', $matiere->getKey())
            ->exists();

        if (! $matiereAssociee) {
            throw new DomainException("La matière n'est pas associée à cette classe.");
        }

        return DB::transaction(function () use ($enseignant, $classe, $matiere): AffectationEnseignant {
            $existe = AffectationEnseignant::query()
                ->where('enseignant_id', $enseignant->getKey())
                ->where('classe_id', $classe->getKey())
                ->where('matiere_id', $matiere->getKey())
                ->exists();

            if ($existe) {
                throw new DomainException('Cet enseignant est déjà affecté à cette matière dans cette classe.');
            }

            return AffectationEnseignant::query()->create([
                'enseignant_id' => $enseignant->getKey(),
                'classe_id' => $classe->getKey(),
                'matiere_id' => $matiere->getKey(),
            ]);
        });
    }
}
