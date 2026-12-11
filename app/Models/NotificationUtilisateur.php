<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationUtilisateur extends Model
{
    use HasFactory;

    protected $table = 'notifications_utilisateurs';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'utilisateur_id',
        'type',
        'titre',
        'contenu',
        'donnees',
        'lu_le',
        'cle_deduplication',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'donnees' => 'array',
            'lu_le' => 'datetime',
        ];
    }

    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'utilisateur_id');
    }

    public function scopeNonLues(Builder $query): Builder
    {
        return $query->whereNull('lu_le');
    }

    public function scopeLues(Builder $query): Builder
    {
        return $query->whereNotNull('lu_le');
    }

    public function estLue(): bool
    {
        return $this->lu_le !== null;
    }

    public function marquerCommeLue(): void
    {
        if ($this->lu_le === null) {
            $this->forceFill(['lu_le' => now()])->save();
        }
    }
}
