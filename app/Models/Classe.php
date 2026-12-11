<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Classe extends Model
{
    use HasFactory;
    use LogsActivity;
    use SoftDeletes;

    protected $table = 'classes';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'annee_scolaire_id',
        'niveau_id',
        'nom',
    ];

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

    public function niveau(): BelongsTo
    {
        return $this->belongsTo(Niveau::class, 'niveau_id');
    }

    public function matieres(): BelongsToMany
    {
        return $this->belongsToMany(Matiere::class, 'matieres_classes', 'classe_id', 'matiere_id')
            ->using(MatiereClasse::class)
            ->withPivot('coefficient')
            ->withTimestamps();
    }

    public function matieresClasses(): HasMany
    {
        return $this->hasMany(MatiereClasse::class, 'classe_id');
    }

    public function affectations(): HasMany
    {
        return $this->hasMany(AffectationEnseignant::class, 'classe_id');
    }

    public function enseignants(): BelongsToMany
    {
        return $this->belongsToMany(Utilisateur::class, 'affectations_enseignants', 'classe_id', 'enseignant_id')
            ->withPivot('matiere_id')
            ->withTimestamps();
    }

    public function inscriptions(): HasMany
    {
        return $this->hasMany(Inscription::class, 'classe_id');
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(Evaluation::class, 'classe_id');
    }

    public function scopePourAnneeScolaire(Builder $query, int $anneeScolaireId): Builder
    {
        return $query->where('annee_scolaire_id', $anneeScolaireId);
    }
}
