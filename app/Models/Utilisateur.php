<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Traits\HasRoles;

class Utilisateur extends Authenticatable
{
    use HasApiTokens;
    use HasFactory;
    use HasRoles;
    use LogsActivity;
    use Notifiable;
    use SoftDeletes;

    public const STATUT_ACTIF = 'actif';

    public const STATUT_INACTIF = 'inactif';

    public const STATUT_SUSPENDU = 'suspendu';

    protected $table = 'utilisateurs';

    protected string $guard_name = 'web';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'prenom',
        'nom',
        'identifiant_connexion',
        'email',
        'telephone',
        'mot_de_passe',
        'statut',
        'doit_changer_mot_de_passe',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'mot_de_passe',
        'remember_token',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'statut' => self::STATUT_ACTIF,
        'doit_changer_mot_de_passe' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mot_de_passe' => 'hashed',
            'doit_changer_mot_de_passe' => 'boolean',
        ];
    }

    public function getAuthPasswordName(): string
    {
        return 'mot_de_passe';
    }

    public function getAuthPassword(): string
    {
        return (string) $this->mot_de_passe;
    }

    /**
     * Normalise automatiquement l'identifiant de connexion.
     */
    protected function identifiantConnexion(): Attribute
    {
        return Attribute::make(
            set: fn (string $value): string => mb_strtolower(trim($value)),
        );
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['prenom', 'nom', 'identifiant_connexion', 'email', 'telephone', 'statut', 'doit_changer_mot_de_passe'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function affectations(): HasMany
    {
        return $this->hasMany(AffectationEnseignant::class, 'enseignant_id');
    }

    public function notificationsUtilisateurs(): HasMany
    {
        return $this->hasMany(NotificationUtilisateur::class, 'utilisateur_id');
    }

    public function inscriptionsModifiees(): HasMany
    {
        return $this->hasMany(Inscription::class, 'statut_modifie_par');
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(Evaluation::class, 'enseignant_id');
    }

    public function evaluationsConfirmees(): HasMany
    {
        return $this->hasMany(Evaluation::class, 'confirme_par');
    }

    public function tuteursLegaux(): HasMany
    {
        return $this->hasMany(TuteurLegal::class, 'utilisateur_id');
    }

    public function eleves(): BelongsToMany
    {
        return $this->belongsToMany(Eleve::class, 'tuteurs_legaux', 'utilisateur_id', 'eleve_id')
            ->withPivot('lien_parente')
            ->withTimestamps();
    }

    public function consultationsNotes(): HasMany
    {
        return $this->hasMany(ConsultationNoteParent::class, 'utilisateur_id');
    }

    public function scopeActifs(Builder $query): Builder
    {
        return $query->where('statut', self::STATUT_ACTIF);
    }

    public function estActif(): bool
    {
        return $this->statut === self::STATUT_ACTIF;
    }

    public function estSuspendu(): bool
    {
        return $this->statut === self::STATUT_SUSPENDU;
    }

    public function nomComplet(): string
    {
        return trim($this->prenom.' '.$this->nom);
    }

    /**
     * Retourne le rôle normalisé exposé par l'API (admin | teacher | parent).
     */
    public function apiRole(): string
    {
        if ($this->hasAnyRole(['Administrateur', 'Responsable pédagogique'])) {
            return 'admin';
        }

        if ($this->hasRole('Enseignant')) {
            return 'teacher';
        }

        if ($this->hasRole('Parent')) {
            return 'parent';
        }

        return 'parent';
    }

    /**
     * Retourne le statut normalisé exposé par l'API (active | suspended).
     */
    public function apiStatus(): string
    {
        return $this->statut === self::STATUT_ACTIF ? 'active' : 'suspended';
    }

    /**
     * Convertit un rôle API (admin | teacher | parent) vers son nom de rôle Spatie.
     */
    public static function spatieRoleFromApi(string $apiRole): string
    {
        return match ($apiRole) {
            'admin' => 'Administrateur',
            'teacher' => 'Enseignant',
            'parent' => 'Parent',
            default => throw new \DomainException("Rôle « {$apiRole} » invalide."),
        };
    }
}
