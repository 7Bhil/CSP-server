<?php

namespace App\Services;

use App\Models\AnneeScolaire;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Facades\DB;

class AnneeScolaireService
{
    /**
     * Crée une nouvelle année scolaire après validation de la cohérence des dates.
     */
    public function creer(string $libelle, CarbonInterface $dateDebut, CarbonInterface $dateFin): AnneeScolaire
    {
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
    public function activer(AnneeScolaire $anneeScolaire): AnneeScolaire
    {
        return DB::transaction(function () use ($anneeScolaire): AnneeScolaire {
            $cible = AnneeScolaire::query()
                ->whereKey($anneeScolaire->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($cible->date_fin->lessThanOrEqualTo($cible->date_debut)) {
                throw new DomainException('Les dates de l\'année scolaire sont incohérentes.');
            }

            AnneeScolaire::query()
                ->where('id', '!=', $cible->getKey())
                ->where('statut', AnneeScolaire::STATUT_ACTIVE)
                ->lockForUpdate()
                ->update(['statut' => AnneeScolaire::STATUT_CLOTUREE]);

            $cible->update(['statut' => AnneeScolaire::STATUT_ACTIVE]);

            return $cible->refresh();
        });
    }

    /**
     * Clôture une année scolaire tout en conservant l'intégralité de son historique.
     */
    public function cloturer(AnneeScolaire $anneeScolaire): AnneeScolaire
    {
        return DB::transaction(function () use ($anneeScolaire): AnneeScolaire {
            $cible = AnneeScolaire::query()
                ->whereKey($anneeScolaire->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $cible->update(['statut' => AnneeScolaire::STATUT_CLOTUREE]);

            return $cible->refresh();
        });
    }
}
