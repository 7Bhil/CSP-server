<?php

namespace App\Services;

use App\Models\ProfilEtablissement;
use Illuminate\Support\Facades\DB;

class ProfilEtablissementService
{
    /**
     * Récupère l'unique profil de l'établissement s'il existe.
     */
    public function obtenir(): ?ProfilEtablissement
    {
        return ProfilEtablissement::query()->first();
    }

    /**
     * Crée ou met à jour l'unique profil de l'établissement.
     *
     * @param  array<string, mixed>  $donnees
     */
    public function enregistrer(array $donnees): ProfilEtablissement
    {
        return DB::transaction(function () use ($donnees): ProfilEtablissement {
            $profil = ProfilEtablissement::query()->lockForUpdate()->first();

            if ($profil === null) {
                return ProfilEtablissement::query()->create($donnees);
            }

            $profil->update($donnees);

            return $profil->refresh();
        });
    }
}
