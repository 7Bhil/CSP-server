<?php

namespace App\Services;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Eleve;
use App\Models\Inscription;
use App\Models\Utilisateur;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class InscriptionService
{
    /**
     * @var list<string>
     */
    private const STATUTS_AUTORISES = [
        Inscription::STATUT_ACTIVE,
        Inscription::STATUT_INACTIVE,
        Inscription::STATUT_TRANSFEREE,
        Inscription::STATUT_CLOTUREE,
    ];

    /**
     * Inscrit un élève dans une classe pour une année scolaire donnée.
     */
    public function inscrire(
        Eleve $eleve,
        AnneeScolaire $anneeScolaire,
        Classe $classe,
        ?Utilisateur $acteur = null
    ): Inscription {
        if ($acteur !== null && ! $acteur->hasPermissionTo('gerer inscriptions')) {
            throw new AuthorizationException("Seule l'administration peut inscrire un élève.");
        }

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
     * Modifie le statut d'une inscription avec validation des statuts, transitions et traçabilité complète.
     */
    public function changerStatut(
        Inscription $inscription,
        string $nouveauStatut,
        Utilisateur $auteur,
        ?string $motif = null,
        ?string $resultat = null
    ): Inscription {
        if (! in_array($nouveauStatut, self::STATUTS_AUTORISES, true)) {
            throw new DomainException("Le statut d'inscription « {$nouveauStatut} » n'est pas valide.");
        }

        return DB::transaction(function () use ($inscription, $nouveauStatut, $auteur, $motif, $resultat): Inscription {
            $cible = Inscription::query()
                ->whereKey($inscription->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($cible->statut === Inscription::STATUT_CLOTUREE && $nouveauStatut !== Inscription::STATUT_CLOTUREE) {
                throw new DomainException('Une inscription clôturée ne peut plus changer de statut.');
            }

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
