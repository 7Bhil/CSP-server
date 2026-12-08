<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Matiere extends Model
{
    use HasFactory;
    use LogsActivity;
    use SoftDeletes;

    protected $table = 'matieres';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'nom',
        'code',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(Classe::class, 'matieres_classes', 'matiere_id', 'classe_id')
            ->using(MatiereClasse::class)
            ->withPivot('coefficient')
            ->withTimestamps();
    }

    public function matieresClasses(): HasMany
    {
        return $this->hasMany(MatiereClasse::class, 'matiere_id');
    }

    public function affectations(): HasMany
    {
        return $this->hasMany(AffectationEnseignant::class, 'matiere_id');
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(Evaluation::class, 'matiere_id');
    }
}
