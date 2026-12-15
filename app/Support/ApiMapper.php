<?php

namespace App\Support;

use App\Models\AnneeScolaire;
use App\Models\Evaluation;
use App\Models\Inscription;
use App\Models\Periode;
use App\Models\Utilisateur;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;

class ApiMapper
{
    public static function requirePermission(?Utilisateur $user, string $permission): Utilisateur
    {
        if ($user === null) {
            throw new ApiException('UNAUTHENTICATED', 'Authentification requise.', 401);
        }

        if (! $user->hasPermissionTo($permission)) {
            throw new AuthorizationException('Action non autorisée.');
        }

        return $user;
    }

    public static function requireAdmin(?Utilisateur $user): Utilisateur
    {
        if ($user === null) {
            throw new ApiException('UNAUTHENTICATED', 'Authentification requise.', 401);
        }

        if ($user->apiRole() !== 'admin') {
            throw new AuthorizationException("Action réservée à l'administration.");
        }

        return $user;
    }

    public static function yearStatusToApi(string $status): string
    {
        return match ($status) {
            AnneeScolaire::STATUT_PLANIFIEE => 'draft',
            AnneeScolaire::STATUT_ACTIVE => 'active',
            AnneeScolaire::STATUT_CLOTUREE => 'closed',
            default => $status,
        };
    }

    public static function yearStatusFromApi(string $status): string
    {
        return match ($status) {
            'draft', AnneeScolaire::STATUT_PLANIFIEE => AnneeScolaire::STATUT_PLANIFIEE,
            'active', AnneeScolaire::STATUT_ACTIVE => AnneeScolaire::STATUT_ACTIVE,
            'closed', AnneeScolaire::STATUT_CLOTUREE => AnneeScolaire::STATUT_CLOTUREE,
            default => throw new DomainException("Statut d'année scolaire « {$status} » invalide."),
        };
    }

    public static function periodStatusToApi(string $status): string
    {
        return match ($status) {
            Periode::STATUT_PLANIFIEE => 'upcoming',
            Periode::STATUT_ACTIVE => 'open',
            Periode::STATUT_CLOTUREE => 'closed',
            default => $status,
        };
    }

    public static function periodStatusFromApi(string $status): string
    {
        return match ($status) {
            'upcoming', Periode::STATUT_PLANIFIEE => Periode::STATUT_PLANIFIEE,
            'open', Periode::STATUT_ACTIVE => Periode::STATUT_ACTIVE,
            'closed', Periode::STATUT_CLOTUREE => Periode::STATUT_CLOTUREE,
            default => throw new DomainException("Statut de période « {$status} » invalide."),
        };
    }

    public static function assessmentStatusToApi(string $status): string
    {
        return match ($status) {
            Evaluation::STATUT_BROUILLON => 'draft',
            Evaluation::STATUT_SOUMISE => 'submitted',
            Evaluation::STATUT_CONFIRMEE => 'confirmed',
            Evaluation::STATUT_REJETEE => 'draft',
            default => $status,
        };
    }

    public static function assessmentStatusFromApi(string $status): string
    {
        return match ($status) {
            'draft', Evaluation::STATUT_BROUILLON => Evaluation::STATUT_BROUILLON,
            'submitted', Evaluation::STATUT_SOUMISE => Evaluation::STATUT_SOUMISE,
            'confirmed', Evaluation::STATUT_CONFIRMEE => Evaluation::STATUT_CONFIRMEE,
            default => throw new DomainException("Statut d'évaluation « {$status} » invalide."),
        };
    }

    public static function enrollmentStatusToApi(string $status): string
    {
        return match ($status) {
            Inscription::STATUT_ACTIVE => 'active',
            Inscription::STATUT_INACTIVE => 'inactive',
            Inscription::STATUT_TRANSFEREE => 'withdrawn',
            Inscription::STATUT_CLOTUREE => 'completed',
            default => $status,
        };
    }

    public static function enrollmentStatusFromApi(string $status): string
    {
        return match ($status) {
            'active', Inscription::STATUT_ACTIVE => Inscription::STATUT_ACTIVE,
            'inactive', Inscription::STATUT_INACTIVE => Inscription::STATUT_INACTIVE,
            'withdrawn', Inscription::STATUT_TRANSFEREE => Inscription::STATUT_TRANSFEREE,
            'completed', Inscription::STATUT_CLOTUREE => Inscription::STATUT_CLOTUREE,
            default => throw new DomainException("Statut d'inscription « {$status} » invalide."),
        };
    }

    public static function guardianRelationshipToApi(string $relationship): string
    {
        return match (mb_strtolower(trim($relationship))) {
            'pere', 'père', 'father' => 'father',
            'mere', 'mère', 'mother' => 'mother',
            'tuteur', 'guardian' => 'guardian',
            default => 'other',
        };
    }
}
