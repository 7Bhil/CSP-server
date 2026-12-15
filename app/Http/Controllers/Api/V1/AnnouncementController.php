<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Annonce;
use App\Models\Utilisateur;
use App\Support\ApiDate;
use App\Support\ApiMapper;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AnnouncementController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var Utilisateur $user */
        $user = $request->user();
        $role = $user->apiRole();

        $query = Annonce::query()
            ->with('auteur')
            ->orderByDesc('publie_le')
            ->orderByDesc('id');

        if ($role === 'parent') {
            $query->whereIn('audience', [Annonce::AUDIENCE_ALL, Annonce::AUDIENCE_PARENTS]);
        } elseif ($role === 'teacher') {
            $query->whereIn('audience', [Annonce::AUDIENCE_ALL, Annonce::AUDIENCE_TEACHERS]);
        }

        $items = $query->limit(100)->get()->map(fn (Annonce $a): array => $this->formatAnnouncement($a))->values()->all();

        return ApiResponse::success($items);
    }

    public function store(Request $request): JsonResponse
    {
        $actor = ApiMapper::requireAdmin($request->user());

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'summary' => ['required', 'string', 'max:500'],
            'body' => ['required', 'string'],
            'audience' => ['required', 'in:all,parents,teachers'],
        ]);

        $annonce = Annonce::query()->create([
            'titre' => trim($validated['title']),
            'resume' => trim($validated['summary']),
            'contenu' => trim($validated['body']),
            'audience' => $validated['audience'],
            'auteur_id' => $actor->id,
            'publie_le' => now(),
        ])->load('auteur');

        return ApiResponse::success($this->formatAnnouncement($annonce), 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatAnnouncement(Annonce $annonce): array
    {
        return [
            'id' => (int) $annonce->id,
            'title' => $annonce->titre,
            'summary' => $annonce->resume,
            'body' => $annonce->contenu,
            'audience' => $annonce->audience,
            'published_at' => ApiDate::toDateTimeString($annonce->publie_le),
            'author_name' => $annonce->auteur?->nomComplet() ?? 'Administration',
            'is_new' => $annonce->publie_le !== null && $annonce->publie_le->greaterThanOrEqualTo(now()->subDays(7)),
        ];
    }
}
