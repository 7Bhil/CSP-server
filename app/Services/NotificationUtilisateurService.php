<?php

namespace App\Services;

use App\Models\NotificationUtilisateur;
use App\Models\Utilisateur;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class NotificationUtilisateurService
{
    /**
     * Envoie une notification à un utilisateur en garantissant la déduplication via cle_deduplication.
     *
     * @param  array<string, mixed>|null  $donnees
     */
    public function envoyer(
        Utilisateur $utilisateur,
        string $type,
        string $titre,
        string $contenu,
        ?array $donnees = null,
        ?string $cleDeduplication = null
    ): NotificationUtilisateur {
        if ($cleDeduplication !== null) {
            $existante = NotificationUtilisateur::query()
                ->where('utilisateur_id', $utilisateur->getKey())
                ->where('cle_deduplication', $cleDeduplication)
                ->first();

            if ($existante !== null) {
                return $existante;
            }
        }

        try {
            return DB::transaction(function () use ($utilisateur, $type, $titre, $contenu, $donnees, $cleDeduplication): NotificationUtilisateur {
                return NotificationUtilisateur::query()->create([
                    'utilisateur_id' => $utilisateur->getKey(),
                    'type' => $type,
                    'titre' => $titre,
                    'contenu' => $contenu,
                    'donnees' => $donnees,
                    'cle_deduplication' => $cleDeduplication,
                ]);
            });
        } catch (QueryException $exception) {
            if ($cleDeduplication !== null) {
                $existante = NotificationUtilisateur::query()
                    ->where('utilisateur_id', $utilisateur->getKey())
                    ->where('cle_deduplication', $cleDeduplication)
                    ->first();

                if ($existante !== null) {
                    return $existante;
                }
            }

            throw $exception;
        }
    }
}
