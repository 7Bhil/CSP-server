<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class AnneeScolaire extends Model
{
    use HasFactory;
    use LogsActivity;

    public const STATUT_PLANIFIEE = 'planifiee';

    public const STATUT_ACTIVE = 'active';

    public const STATUT_CLOTUREE = 'cloturee';

    protected $table = 'annees_scolaires';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'libelle',
        'date_debut',
        'date_fin',
        'statut',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date_debut' => 'date',
            'date_fin' => 'date',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function periodes(): HasMany
    {
        return $this->hasMany(Periode::class, 'annee_scolaire_id')->orderBy('ordre');
    }

    public function classes(): HasMany
    {
        return $this->hasMany(Classe::class, 'annee_scolaire_id');
    }

    public function inscriptions(): HasMany
    {
        return $this->hasMany(Inscription::class, 'annee_scolaire_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('statut', self::STATUT_ACTIVE);
    }

    public function scopeCloturees(Builder $query): Builder
    {
        return $query->where('statut', self::STATUT_CLOTUREE);
    }

    public function estActive(): bool
    {
        return $this->statut === self::STATUT_ACTIVE;
    }

    public function estCloturee(): bool
    {
        return $this->statut === self::STATUT_CLOTUREE;
    }
}
