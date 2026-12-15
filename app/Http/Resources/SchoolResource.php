<?php

namespace App\Http\Resources;

use App\Models\Niveau;
use App\Models\ProfilEtablissement;
use App\Support\ApiDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin ProfilEtablissement
 */
class SchoolResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $coordonnees = is_array($this->coordonnees) ? $this->coordonnees : [];
        $levels = Niveau::query()->ordonnes()->pluck('nom')->values()->all();

        return [
            'name' => $this->nom,
            'slogan' => $this->slogan,
            'about' => array_values(is_array($this->presentation) ? $this->presentation : []),
            'highlights' => array_values(is_array($this->points_forts) ? $this->points_forts : []),
            'key_figures' => array_values(is_array($this->chiffres_cles) ? $this->chiffres_cles : []),
            'contact' => [
                'address' => $coordonnees['address'] ?? $coordonnees['adresse'] ?? null,
                'phones' => array_values(is_array($coordonnees['phones'] ?? null)
                    ? $coordonnees['phones']
                    : (is_array($coordonnees['telephones'] ?? null) ? $coordonnees['telephones'] : [])),
                'email' => $coordonnees['email'] ?? null,
                'opening_hours' => $coordonnees['opening_hours'] ?? $coordonnees['horaires'] ?? null,
            ],
            'logo_url' => $this->formatAssetUrl($this->chemin_logo),
            'hero_image_url' => $this->formatAssetUrl($this->chemin_image_banniere),
            'levels' => $levels,
            'updated_at' => ApiDate::toDateTimeString($this->updated_at),
        ];
    }

    private function formatAssetUrl(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://') || str_starts_with($path, '/')) {
            return $path;
        }

        return Storage::disk('public')->url($path);
    }
}
