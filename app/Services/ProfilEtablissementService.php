<?php

namespace App\Services;

use App\Models\ProfilEtablissement;
use Illuminate\Support\Facades\DB;

class ProfilEtablissementService
{
    private const SINGLETON_ID = 1;

    /**
     * Récupère l'unique profil de l'établissement s'il existe.
     */
    public function obtenir(): ?ProfilEtablissement
    {
        return ProfilEtablissement::query()->find(self::SINGLETON_ID)
            ?? ProfilEtablissement::query()->first();
    }

    /**
     * Crée ou met à jour l'unique profil de l'établissement (garanti par clé primaire singleton id = 1).
     *
     * @param  array<string, mixed>  $donnees
     */
    public function enregistrer(array $donnees): ProfilEtablissement
    {
        return DB::transaction(function () use ($donnees): ProfilEtablissement {
            $profil = ProfilEtablissement::query()
                ->whereKey(self::SINGLETON_ID)
                ->lockForUpdate()
                ->first();

            if ($profil === null) {
                $profil = new ProfilEtablissement($donnees);
                $profil->id = self::SINGLETON_ID;
                $profil->save();

                return $profil->refresh();
            }

            $profil->update($donnees);

            return $profil->refresh();
        });
    }
}
