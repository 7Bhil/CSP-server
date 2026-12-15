<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Annonce extends Model
{
    use HasFactory;
    use LogsActivity;

    public const AUDIENCE_ALL = 'all';

    public const AUDIENCE_PARENTS = 'parents';

    public const AUDIENCE_TEACHERS = 'teachers';

    protected $table = 'annonces';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'titre',
        'resume',
        'contenu',
        'audience',
        'auteur_id',
        'publie_le',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'publie_le' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'auteur_id');
    }
}
