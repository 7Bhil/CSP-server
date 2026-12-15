<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Utilisateur;
use App\Support\ApiDate;
use App\Support\ApiMapper;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\Activitylog\Models\Activity;

class ActivityLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        ApiMapper::requirePermission($request->user(), 'consulter journal activites');

        $query = Activity::query()
            ->with('causer')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($request->filled('q')) {
            $term = '%'.mb_strtolower(trim((string) $request->query('q'))).'%';
            $query->where(function ($sub) use ($term): void {
                $sub->whereRaw('LOWER(description) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(log_name) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(subject_type) LIKE ?', [$term]);
            });
        }

        $logs = $query->limit(150)->get()->map(function (Activity $activity): array {
            $causer = $activity->causer;
            $actorName = $causer instanceof Utilisateur ? $causer->nomComplet() : 'Système';
            $actorRole = $causer instanceof Utilisateur ? $causer->apiRole() : 'admin';

            $subjectShort = $activity->subject_type !== null
                ? class_basename($activity->subject_type).'#'.$activity->subject_id
                : ($activity->log_name ?? 'Système');

            $props = $activity->properties?->toArray() ?? [];
            $details = isset($props['reason'])
                ? (string) $props['reason']
                : ($props !== [] ? json_encode($props, JSON_UNESCAPED_UNICODE) : '');

            return [
                'id' => (int) $activity->id,
                'actor_name' => $actorName,
                'actor_role' => $actorRole,
                'action' => (string) $activity->description,
                'target' => $subjectShort,
                'details' => (string) $details,
                'created_at' => ApiDate::toDateTimeString($activity->created_at),
            ];
        })->values()->all();

        return ApiResponse::success($logs);
    }
}
