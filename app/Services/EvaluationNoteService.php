<?php

namespace App\Services;

use App\Models\AffectationEnseignant;
use App\Models\Classe;
use App\Models\Evaluation;
use App\Models\Inscription;
use App\Models\Matiere;
use App\Models\MatiereClasse;
use App\Models\Note;
use App\Models\Periode;
use App\Models\Utilisateur;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class EvaluationNoteService
{
    public const NOTE_MIN = 0.00;

    public const NOTE_MAX = 20.00;

    /**
     * Crée une évaluation après vérification de l'association matière-classe, de la période et de l'affectation enseignant.
     */
    public function creerEvaluation(
        Classe $classe,
        Matiere $matiere,
        Periode $periode,
        Utilisateur $enseignant,
        string $type,
        string $titre,
        CarbonInterface $dateEvaluation
    ): Evaluation {
        if ($periode->annee_scolaire_id !== $classe->annee_scolaire_id) {
            throw new DomainException("La période n'appartient pas à l'année scolaire de la classe.");
        }

        $matiereAssociee = MatiereClasse::query()
            ->where('classe_id', $classe->getKey())
            ->where('matiere_id', $matiere->getKey())
            ->exists();

        if (! $matiereAssociee) {
            throw new DomainException("La matière n'est pas associée à cette classe.");
        }

        $enseignantAffecte = AffectationEnseignant::query()
            ->where('enseignant_id', $enseignant->getKey())
            ->where('classe_id', $classe->getKey())
            ->where('matiere_id', $matiere->getKey())
            ->exists();

        if (! $enseignantAffecte) {
            throw new DomainException("L'enseignant n'est pas affecté à cette matière dans cette classe.");
        }

        return DB::transaction(function () use ($classe, $matiere, $periode, $enseignant, $type, $titre, $dateEvaluation): Evaluation {
            return Evaluation::query()->create([
                'classe_id' => $classe->getKey(),
                'matiere_id' => $matiere->getKey(),
                'periode_id' => $periode->getKey(),
                'enseignant_id' => $enseignant->getKey(),
                'type' => $type,
                'titre' => $titre,
                'date_evaluation' => $dateEvaluation,
                'statut' => Evaluation::STATUT_BROUILLON,
                'version' => 1,
            ]);
        });
    }

    /**
     * Saisit ou met à jour une note pour une inscription donnée.
     */
    public function saisirNote(
        Evaluation $evaluation,
        Inscription $inscription,
        ?float $valeur,
        bool $estAbsent = false,
        ?string $commentaire = null,
        bool $necessiteVerification = false,
        float $noteMin = self::NOTE_MIN,
        float $noteMax = self::NOTE_MAX,
        ?Utilisateur $acteur = null
    ): Note {
        if ($acteur !== null) {
            $estProprietaire = $evaluation->enseignant_id === $acteur->getKey();
            $peutConfirmer = $acteur->hasPermissionTo('confirmer notes');

            if (! $estProprietaire && ! $peutConfirmer) {
                throw new AuthorizationException("Vous n'êtes pas autorisé à saisir des notes pour cette évaluation.");
            }
        }

        if ($inscription->classe_id !== $evaluation->classe_id) {
            throw new DomainException("L'inscription ne correspond pas à la classe de l'évaluation.");
        }

        if ($estAbsent) {
            $valeur = null;
        } elseif ($valeur !== null && ($valeur < $noteMin || $valeur > $noteMax)) {
            throw new DomainException("La note doit être comprise entre {$noteMin} et {$noteMax}.");
        }

        return DB::transaction(function () use ($evaluation, $inscription, $valeur, $estAbsent, $commentaire, $necessiteVerification): Note {
            $cible = Evaluation::query()
                ->whereKey($evaluation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($cible->statut !== Evaluation::STATUT_BROUILLON) {
                throw new DomainException('Impossible de modifier une note sur une évaluation déjà soumise ou confirmée.');
            }

            return Note::query()->updateOrCreate(
                [
                    'evaluation_id' => $cible->getKey(),
                    'inscription_id' => $inscription->getKey(),
                ],
                [
                    'valeur' => $valeur,
                    'est_absent' => $estAbsent,
                    'commentaire' => $commentaire,
                    'necessite_verification' => $necessiteVerification,
                ]
            );
        });
    }

    /**
     * Soumet une évaluation pour validation pédagogique.
     */
    public function soumettre(Evaluation $evaluation, Utilisateur $acteur): Evaluation
    {
        if (! $acteur->hasPermissionTo('soumettre notes') && $evaluation->enseignant_id !== $acteur->getKey()) {
            throw new AuthorizationException("Vous n'êtes pas autorisé à soumettre cette évaluation.");
        }

        return DB::transaction(function () use ($evaluation): Evaluation {
            $cible = Evaluation::query()->whereKey($evaluation->getKey())->lockForUpdate()->firstOrFail();

            if ($cible->estConfirmee()) {
                throw new DomainException("L'évaluation est déjà confirmée.");
            }

            $cible->update([
                'statut' => Evaluation::STATUT_SOUMISE,
                'soumis_le' => now(),
            ]);

            return $cible->refresh();
        });
    }

    /**
     * Confirme une évaluation soumise (réservé aux utilisateurs autorisés).
     */
    public function confirmer(Evaluation $evaluation, Utilisateur $confirmateur): Evaluation
    {
        if (! $confirmateur->hasPermissionTo('confirmer notes')) {
            throw new AuthorizationException("Vous n'avez pas la permission de confirmer les notes.");
        }

        return DB::transaction(function () use ($evaluation, $confirmateur): Evaluation {
            $cible = Evaluation::query()->whereKey($evaluation->getKey())->lockForUpdate()->firstOrFail();

            if ($cible->statut !== Evaluation::STATUT_SOUMISE) {
                throw new DomainException('Seule une évaluation soumise peut être confirmée.');
            }

            $cible->update([
                'statut' => Evaluation::STATUT_CONFIRMEE,
                'confirme_le' => now(),
                'confirme_par' => $confirmateur->getKey(),
            ]);

            return $cible->refresh();
        });
    }

    /**
     * Réouvre une évaluation et incrémente son numéro de version.
     */
    public function creerNouvelleVersion(Evaluation $evaluation, Utilisateur $acteur): Evaluation
    {
        if (! $acteur->hasPermissionTo('confirmer notes')) {
            throw new AuthorizationException("Vous n'avez pas la permission de rouvrir une évaluation.");
        }

        return DB::transaction(function () use ($evaluation): Evaluation {
            $cible = Evaluation::query()->whereKey($evaluation->getKey())->lockForUpdate()->firstOrFail();

            if (! in_array($cible->statut, [Evaluation::STATUT_SOUMISE, Evaluation::STATUT_CONFIRMEE], true)) {
                throw new DomainException('Seule une évaluation soumise ou confirmée peut être rouverte.');
            }

            $cible->update([
                'statut' => Evaluation::STATUT_BROUILLON,
                'version' => $cible->version + 1,
                'soumis_le' => null,
                'confirme_le' => null,
                'confirme_par' => null,
            ]);

            return $cible->refresh();
        });
    }
}
