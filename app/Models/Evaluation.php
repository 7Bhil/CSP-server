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

class Evaluation extends Model
{
    use HasFactory;
    use LogsActivity;
    use SoftDeletes;

    public const STATUT_BROUILLON = 'brouillon';

    public const STATUT_SOUMISE = 'soumise';

    public const STATUT_CONFIRMEE = 'confirmee';

    public const STATUT_REJETEE = 'rejetee';

    protected $table = 'evaluations';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'classe_id',
        'matiere_id',
        'periode_id',
        'enseignant_id',
        'type',
        'titre',
        'date_evaluation',
        'statut',
        'soumis_le',
        'confirme_le',
        'confirme_par',
        'version',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'statut' => self::STATUT_BROUILLON,
        'version' => 1,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date_evaluation' => 'date',
            'soumis_le' => 'datetime',
            'confirme_le' => 'datetime',
            'version' => 'integer',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class, 'classe_id');
    }

    public function matiere(): BelongsTo
    {
        return $this->belongsTo(Matiere::class, 'matiere_id');
    }

    public function periode(): BelongsTo
    {
        return $this->belongsTo(Periode::class, 'periode_id');
    }

    public function enseignant(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'enseignant_id');
    }

    public function confirmePar(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'confirme_par');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(Note::class, 'evaluation_id');
    }

    public function scopeConfirmees(Builder $query): Builder
    {
        return $query->where('statut', self::STATUT_CONFIRMEE);
    }

    public function scopeSoumises(Builder $query): Builder
    {
        return $query->where('statut', self::STATUT_SOUMISE);
    }

    public function estConfirmee(): bool
    {
        return $this->statut === self::STATUT_CONFIRMEE;
    }
}
