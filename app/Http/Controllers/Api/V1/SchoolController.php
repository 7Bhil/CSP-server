<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\SchoolResource;
use App\Models\ProfilEtablissement;
use App\Services\ProfilEtablissementService;
use App\Support\ApiMapper;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SchoolController extends Controller
{
    public function showPublic(ProfilEtablissementService $service): JsonResponse
    {
        $profil = $service->obtenir() ?? new ProfilEtablissement([
            'nom' => 'Complexe Scolaire Protestant',
            'slogan' => 'Excellence académique, discipline et valeurs humaines',
            'presentation' => [],
            'points_forts' => [],
            'chiffres_cles' => [],
            'coordonnees' => [
                'address' => null,
                'phones' => [],
                'email' => null,
                'opening_hours' => '08h00 - 17h00',
            ],
        ]);

        return ApiResponse::success(new SchoolResource($profil));
    }

    public function update(Request $request, ProfilEtablissementService $service): JsonResponse
    {
        ApiMapper::requireAdmin($request->user());

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slogan' => ['nullable', 'string', 'max:255'],
            'about' => ['sometimes', 'array'],
            'about.*' => ['string'],
            'highlights' => ['sometimes', 'array'],
            'highlights.*.title' => ['required', 'string', 'max:255'],
            'highlights.*.text' => ['required', 'string'],
            'key_figures' => ['sometimes', 'array'],
            'key_figures.*.label' => ['required', 'string', 'max:255'],
            'key_figures.*.value' => ['required', 'string', 'max:255'],
            'contact' => ['sometimes', 'array'],
            'contact.address' => ['nullable', 'string', 'max:500'],
            'contact.phones' => ['sometimes', 'array'],
            'contact.phones.*' => ['string', 'max:50'],
            'contact.email' => ['nullable', 'email', 'max:255'],
            'contact.opening_hours' => ['nullable', 'string', 'max:255'],
        ]);

        $profil = $service->enregistrer([
            'nom' => $validated['name'],
            'slogan' => $validated['slogan'] ?? null,
            'presentation' => $validated['about'] ?? [],
            'points_forts' => $validated['highlights'] ?? [],
            'chiffres_cles' => $validated['key_figures'] ?? [],
            'coordonnees' => [
                'address' => $validated['contact']['address'] ?? null,
                'phones' => array_values($validated['contact']['phones'] ?? []),
                'email' => $validated['contact']['email'] ?? null,
                'opening_hours' => $validated['contact']['opening_hours'] ?? null,
            ],
        ]);

        return ApiResponse::success(new SchoolResource($profil));
    }

    public function uploadImage(Request $request, ProfilEtablissementService $service): JsonResponse
    {
        ApiMapper::requireAdmin($request->user());

        $validated = $request->validate([
            'type' => ['required', 'in:logo,hero'],
            'file' => ['required', 'file', 'image', 'max:4096'],
        ]);

        $storedPath = $request->file('file')->store('school', 'public');
        $existing = $service->obtenir();

        $field = $validated['type'] === 'logo' ? 'chemin_logo' : 'chemin_image_banniere';
        $payload = [$field => $storedPath];

        if ($existing === null) {
            $payload['nom'] = 'Complexe Scolaire Protestant';
        }

        $profil = $service->enregistrer($payload);

        return ApiResponse::success(new SchoolResource($profil));
    }
}
