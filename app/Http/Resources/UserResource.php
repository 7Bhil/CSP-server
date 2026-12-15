<?php

namespace App\Http\Resources;

use App\Models\Utilisateur;
use App\Support\ApiDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Utilisateur
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'first_name' => $this->prenom,
            'last_name' => $this->nom,
            'name' => $this->nomComplet(),
            'login' => $this->identifiant_connexion,
            'email' => $this->email,
            'phone' => $this->telephone,
            'role' => $this->apiRole(),
            'status' => $this->apiStatus(),
            'must_change_password' => (bool) $this->doit_changer_mot_de_passe,
            'is_suspended' => $this->estSuspendu(),
            'created_at' => ApiDate::toDateTimeString($this->created_at),
            'updated_at' => ApiDate::toDateTimeString($this->updated_at),
        ];
    }
}
