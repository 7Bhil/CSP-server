<?php

namespace App\Services;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Eleve;
use App\Models\Inscription;
use App\Models\Utilisateur;
use DomainException;
use Illuminate\Support\Facades\DB;

class InscriptionService
{
    /**
     * Inscrit un élève dans une classe pour une année scolaire donnée.
     */
    public function inscrire(Eleve $eleve, AnneeScolaire $anneeScolaire, Classe $classe): Inscription
    {
        if ($classe->annee_scolaire_id !== $anneeScolaire->getKey()) {
            throw new DomainException("La classe sélectionnée n'appartient pas à cette année scolaire.");
        }

        return DB::transaction(function () use ($eleve, $anneeScolaire, $classe): Inscription {
            $dejaInscrit = Inscription::query()
                ->where('eleve_id', $eleve->getKey())
                ->where('annee_scolaire_id', $anneeScolaire->getKey())
                ->lockForUpdate()
                ->exists();

            if ($dejaInscrit) {
                throw new DomainException("L'élève possède déjà une inscription pour cette année scolaire.");
            }

            return Inscription::query()->create([
                'eleve_id' => $eleve->getKey(),
                'annee_scolaire_id' => $anneeScolaire->getKey(),
                'classe_id' => $classe->getKey(),
                'statut' => Inscription::STATUT_ACTIVE,
            ]);
        });
    }

    /**
     * Modifie le statut d'une inscription avec traçabilité complète.
     */
    public function changerStatut(
        Inscription $inscription,
        string $nouveauStatut,
        Utilisateur $auteur,
        ?string $motif = null,
        ?string $resultat = null
    ): Inscription {
        return DB::transaction(function () use ($inscription, $nouveauStatut, $auteur, $motif, $resultat): Inscription {
            $cible = Inscription::query()
                ->whereKey($inscription->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $cible->update([
                'statut' => $nouveauStatut,
                'motif_inactivite' => $motif,
                'resultat' => $resultat ?? $cible->resultat,
                'statut_modifie_le' => now(),
                'statut_modifie_par' => $auteur->getKey(),
            ]);

            return $cible->refresh();
        });
    }
}
