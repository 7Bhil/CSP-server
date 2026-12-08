<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Periode extends Model
{
    use HasFactory;
    use LogsActivity;

    public const STATUT_PLANIFIEE = 'planifiee';

    public const STATUT_ACTIVE = 'active';

    public const STATUT_CLOTUREE = 'cloturee';

    protected $table = 'periodes';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'annee_scolaire_id',
        'nom',
        'ordre',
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
            'ordre' => 'integer',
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

    public function anneeScolaire(): BelongsTo
    {
        return $this->belongsTo(AnneeScolaire::class, 'annee_scolaire_id');
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(Evaluation::class, 'periode_id');
    }

    public function scopeActives(Builder $query): Builder
    {
        return $query->where('statut', self::STATUT_ACTIVE);
    }

    public function scopeOrdonnees(Builder $query): Builder
    {
        return $query->orderBy('ordre');
    }
}
