<?php

namespace App\Services;

use App\Models\AnneeScolaire;
use App\Models\Utilisateur;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class AnneeScolaireService
{
    /**
     * Crée une nouvelle année scolaire après validation de la cohérence des dates.
     */
    public function creer(
        string $libelle,
        CarbonInterface $dateDebut,
        CarbonInterface $dateFin,
        ?Utilisateur $acteur = null
    ): AnneeScolaire {
        $this->autoriserAdministration($acteur);

        if ($dateFin->lessThanOrEqualTo($dateDebut)) {
            throw new DomainException('La date de fin doit être postérieure à la date de début.');
        }

        return AnneeScolaire::query()->create([
            'libelle' => $libelle,
            'date_debut' => $dateDebut,
            'date_fin' => $dateFin,
            'statut' => AnneeScolaire::STATUT_PLANIFIEE,
        ]);
    }

    /**
     * Active une année scolaire et clôture toute autre année active dans une transaction verrouillée.
     */
    public function activer(AnneeScolaire $anneeScolaire, ?Utilisateur $acteur = null): AnneeScolaire
    {
        $this->autoriserAdministration($acteur);

        return DB::transaction(function () use ($anneeScolaire): AnneeScolaire {
            // Verrouiller l'ensemble des années pour éviter toute activation concurrente même si aucune n'est active
            $toutesLesAnnees = AnneeScolaire::query()
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $cible = $toutesLesAnnees->firstWhere('id', $anneeScolaire->getKey());

            if ($cible === null) {
                throw new DomainException('Année scolaire introuvable.');
            }

            if ($cible->date_fin->lessThanOrEqualTo($cible->date_debut)) {
                throw new DomainException("Les dates de l'année scolaire sont incohérentes.");
            }

            AnneeScolaire::query()
                ->where('id', '!=', $cible->getKey())
                ->where('statut', AnneeScolaire::STATUT_ACTIVE)
                ->update(['statut' => AnneeScolaire::STATUT_CLOTUREE]);

            $cible->update(['statut' => AnneeScolaire::STATUT_ACTIVE]);

            return $cible->refresh();
        });
    }

    /**
     * Clôture une année scolaire tout en conservant l'intégralité de son historique.
     */
    public function cloturer(AnneeScolaire $anneeScolaire, ?Utilisateur $acteur = null): AnneeScolaire
    {
        $this->autoriserAdministration($acteur);

        return DB::transaction(function () use ($anneeScolaire): AnneeScolaire {
            $cible = AnneeScolaire::query()
                ->whereKey($anneeScolaire->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $cible->update(['statut' => AnneeScolaire::STATUT_CLOTUREE]);

            return $cible->refresh();
        });
    }

    private function autoriserAdministration(?Utilisateur $acteur): void
    {
        if ($acteur !== null && ! $acteur->hasPermissionTo('gerer annees scolaires')) {
            throw new AuthorizationException("Action réservée à l'administration.");
        }
    }
}
