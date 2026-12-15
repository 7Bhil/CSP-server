<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use App\Models\NotificationUtilisateur;
use App\Models\Utilisateur;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var Utilisateur $user */
        $user = $request->user();

        $onlyUnread = filter_var($request->query('unread', false), FILTER_VALIDATE_BOOLEAN);

        $query = NotificationUtilisateur::query()
            ->where('utilisateur_id', $user->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($onlyUnread) {
            $query->nonLues();
        }

        $perPage = ApiResponse::resolvePerPage($request);
        $page = ApiResponse::resolvePage($request);
        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        $unreadCount = NotificationUtilisateur::query()
            ->where('utilisateur_id', $user->id)
            ->nonLues()
            ->count();

        $items = array_map(
            fn (NotificationUtilisateur $item): array => (new NotificationResource($item))->resolve($request),
            $paginator->items(),
        );

        return response()->json(
            data: [
                'data' => $items,
                'meta' => [
                    'page' => (int) $paginator->currentPage(),
                    'per_page' => min((int) $paginator->perPage(), ApiResponse::MAX_PER_PAGE),
                    'total' => (int) $paginator->total(),
                    'last_page' => (int) $paginator->lastPage(),
                    'unread_count' => $unreadCount,
                ],
            ],
            status: 200,
            options: JSON_UNESCAPED_UNICODE,
        );
    }

    public function unreadCount(Request $request): JsonResponse
    {
        /** @var Utilisateur $user */
        $user = $request->user();

        $count = NotificationUtilisateur::query()
            ->where('utilisateur_id', $user->id)
            ->nonLues()
            ->count();

        return ApiResponse::success(['count' => $count]);
    }

    public function markRead(Request $request, int $id): Response
    {
        /** @var Utilisateur $user */
        $user = $request->user();

        $notification = NotificationUtilisateur::query()
            ->where('utilisateur_id', $user->id)
            ->findOrFail($id);

        $notification->marquerCommeLue();

        return response()->noContent();
    }

    public function markAllRead(Request $request): Response
    {
        /** @var Utilisateur $user */
        $user = $request->user();

        NotificationUtilisateur::query()
            ->where('utilisateur_id', $user->id)
            ->nonLues()
            ->update(['lu_le' => now()]);

        return response()->noContent();
    }
}
