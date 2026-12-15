<?php

namespace App\Http\Resources;

use App\Models\Eleve;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin Eleve
 */
class StudentRefResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $photoUrl = null;
        if (is_string($this->chemin_photo) && $this->chemin_photo !== '') {
            $photoUrl = (str_starts_with($this->chemin_photo, 'http://') || str_starts_with($this->chemin_photo, 'https://') || str_starts_with($this->chemin_photo, '/'))
                ? $this->chemin_photo
                : Storage::disk('public')->url($this->chemin_photo);
        }

        return [
            'id' => (int) $this->id,
            'first_name' => $this->prenom,
            'last_name' => $this->nom,
            'matricule' => $this->matricule,
            'photo_url' => $photoUrl,
        ];
    }
}
