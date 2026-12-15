<?php

namespace App\Http\Resources;

use App\Models\NotificationUtilisateur;
use App\Support\ApiDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin NotificationUtilisateur
 */
class NotificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'type' => $this->type,
            'title' => $this->titre,
            'body' => $this->contenu,
            'data' => is_array($this->donnees) ? $this->donnees : (object) [],
            'read_at' => ApiDate::toDateTimeString($this->lu_le),
            'created_at' => ApiDate::toDateTimeString($this->created_at),
        ];
    }
}
