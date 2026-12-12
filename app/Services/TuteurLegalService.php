<?php

namespace App\Services;

use App\Models\ConsultationNoteParent;
use App\Models\Eleve;
use App\Models\TuteurLegal;
use App\Models\Utilisateur;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class TuteurLegalService
{
    /**
     * Associe un utilisateur ayant le rôle Parent à un élève.
     */
    public function lierParent(Utilisateur $parent, Eleve $eleve, string $lienParente): TuteurLegal
    {
        if (! $parent->hasRole('Parent')) {
            throw new DomainException("L'utilisateur doit posséder le rôle Parent.");
        }

        return DB::transaction(function () use ($parent, $eleve, $lienParente): TuteurLegal {
            return TuteurLegal::query()->updateOrCreate(
                [
                    'eleve_id' => $eleve->getKey(),
                    'utilisateur_id' => $parent->getKey(),
                ],
                [
                    'lien_parente' => $lienParente,
                ]
            );
        });
    }

    /**
     * Vérifie le lien de parenté et enregistre la consultation des notes par le parent.
     */
    public function enregistrerConsultationNotes(Utilisateur $parent, Eleve $eleve): ConsultationNoteParent
    {
        if (! $parent->hasRole('Parent') || ! $parent->hasPermissionTo('consulter notes enfants')) {
            throw new AuthorizationException("L'utilisateur n'est pas autorisé à consulter les notes des enfants.");
        }

        $estLie = TuteurLegal::query()
            ->where('utilisateur_id', $parent->getKey())
            ->where('eleve_id', $eleve->getKey())
            ->exists();

        if (! $estLie) {
            throw new AuthorizationException("Ce parent n'est pas lié à cet élève.");
        }

        return DB::transaction(function () use ($parent, $eleve): ConsultationNoteParent {
            return ConsultationNoteParent::query()->updateOrCreate(
                [
                    'utilisateur_id' => $parent->getKey(),
                    'eleve_id' => $eleve->getKey(),
                ],
                [
                    'derniere_consultation_le' => now(),
                ]
            );
        });
    }
}
