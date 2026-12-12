<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Inscription extends Model
{
    use HasFactory;
    use LogsActivity;
    use SoftDeletes;

    public const STATUT_ACTIVE = 'active';

    public const STATUT_INACTIVE = 'inactive';

    public const STATUT_TRANSFEREE = 'transferee';

    public const STATUT_CLOTUREE = 'cloturee';

    protected $table = 'inscriptions';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'eleve_id',
        'annee_scolaire_id',
        'classe_id',
        'statut',
        'resultat',
        'motif_inactivite',
        'statut_modifie_le',
        'statut_modifie_par',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'statut' => self::STATUT_ACTIVE,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'statut_modifie_le' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function eleve(): BelongsTo
    {
        return $this->belongsTo(Eleve::class, 'eleve_id');
    }

    public function anneeScolaire(): BelongsTo
    {
        return $this->belongsTo(AnneeScolaire::class, 'annee_scolaire_id');
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class, 'classe_id');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(Note::class, 'inscription_id');
    }

    public function statutModifiePar(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'statut_modifie_par');
    }

    public function scopeActives(Builder $query): Builder
    {
        return $query->where('statut', self::STATUT_ACTIVE);
    }

    public function scopePourAnneeScolaire(Builder $query, int $anneeScolaireId): Builder
    {
        return $query->where('annee_scolaire_id', $anneeScolaireId);
    }

    public function estActive(): bool
    {
        return $this->statut === self::STATUT_ACTIVE;
    }
}
