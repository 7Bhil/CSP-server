<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class ProfilEtablissement extends Model
{
    use HasFactory;
    use LogsActivity;

    protected $table = 'profils_etablissement';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'nom',
        'slogan',
        'presentation',
        'points_forts',
        'chiffres_cles',
        'coordonnees',
        'chemin_logo',
        'chemin_image_banniere',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'presentation' => 'array',
            'points_forts' => 'array',
            'chiffres_cles' => 'array',
            'coordonnees' => 'array',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
