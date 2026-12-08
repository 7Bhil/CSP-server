<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Eleve extends Model
{
    use HasFactory;
    use LogsActivity;
    use SoftDeletes;

    protected $table = 'eleves';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'matricule',
        'prenom',
        'nom',
        'date_naissance',
        'sexe',
        'chemin_photo',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date_naissance' => 'date',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function inscriptions(): HasMany
    {
        return $this->hasMany(Inscription::class, 'eleve_id');
    }

    public function tuteursLegaux(): HasMany
    {
        return $this->hasMany(TuteurLegal::class, 'eleve_id');
    }

    public function parents(): BelongsToMany
    {
        return $this->belongsToMany(Utilisateur::class, 'tuteurs_legaux', 'eleve_id', 'utilisateur_id')
            ->withPivot('lien_parente')
            ->withTimestamps();
    }

    public function consultationsNotes(): HasMany
    {
        return $this->hasMany(ConsultationNoteParent::class, 'eleve_id');
    }
}
