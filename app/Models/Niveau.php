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

class Niveau extends Model
{
    use HasFactory;
    use LogsActivity;
    use SoftDeletes;

    protected $table = 'niveaux';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'nom',
        'ordre',
        'niveau_suivant_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ordre' => 'integer',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function niveauSuivant(): BelongsTo
    {
        return $this->belongsTo(self::class, 'niveau_suivant_id');
    }

    public function niveauxPrecedents(): HasMany
    {
        return $this->hasMany(self::class, 'niveau_suivant_id');
    }

    public function classes(): HasMany
    {
        return $this->hasMany(Classe::class, 'niveau_id');
    }

    public function scopeOrdonnes(Builder $query): Builder
    {
        return $query->orderBy('ordre');
    }
}
