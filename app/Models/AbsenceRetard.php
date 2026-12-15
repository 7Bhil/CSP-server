<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class AbsenceRetard extends Model
{
    use HasFactory;
    use LogsActivity;

    public const TYPE_ABSENCE = 'absence';

    public const TYPE_RETARD = 'retard';

    public const STATUT_PENDING = 'pending';

    public const STATUT_VALIDATED = 'validated';

    protected $table = 'absences_retards';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'eleve_id',
        'classe_id',
        'date_evenement',
        'type',
        'motif',
        'statut',
        'enregistre_par',
        'valide_par',
        'valide_le',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date_evenement' => 'date',
            'valide_le' => 'datetime',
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

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class, 'classe_id');
    }

    public function enregistrePar(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'enregistre_par');
    }

    public function validePar(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'valide_par');
    }
}
