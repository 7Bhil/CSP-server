<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Note extends Model
{
    use HasFactory;
    use LogsActivity;

    protected $table = 'notes';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'evaluation_id',
        'inscription_id',
        'valeur',
        'est_absent',
        'commentaire',
        'necessite_verification',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'est_absent' => false,
        'necessite_verification' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'valeur' => 'decimal:2',
            'est_absent' => 'boolean',
            'necessite_verification' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(Evaluation::class, 'evaluation_id');
    }

    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class, 'inscription_id');
    }

    public function scopeNecessitantVerification(Builder $query): Builder
    {
        return $query->where('necessite_verification', true);
    }

    public function scopeAbsences(Builder $query): Builder
    {
        return $query->where('est_absent', true);
    }
}
