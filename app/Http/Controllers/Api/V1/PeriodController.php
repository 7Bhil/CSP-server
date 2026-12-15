<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PeriodResource;
use App\Models\Periode;
use App\Support\ApiMapper;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PeriodController extends Controller
{
    public function update(Request $request, int $id): JsonResponse
    {
        ApiMapper::requirePermission($request->user(), 'gerer periodes');

        $period = Periode::query()->findOrFail($id);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'starts_on' => ['sometimes', 'date'],
            'ends_on' => ['sometimes', 'date'],
            'status' => ['sometimes', 'in:upcoming,open,closed'],
        ]);

        $updates = [];
        if (array_key_exists('name', $validated)) {
            $updates['nom'] = $validated['name'];
        }
        if (array_key_exists('starts_on', $validated)) {
            $updates['date_debut'] = $validated['starts_on'];
        }
        if (array_key_exists('ends_on', $validated)) {
            $updates['date_fin'] = $validated['ends_on'];
        }
        if (array_key_exists('status', $validated)) {
            $updates['statut'] = ApiMapper::periodStatusFromApi($validated['status']);
        }

        DB::transaction(function () use ($period, $updates): void {
            if (($updates['statut'] ?? null) === Periode::STATUT_ACTIVE) {
                Periode::query()
                    ->where('annee_scolaire_id', $period->annee_scolaire_id)
                    ->where('id', '!=', $period->id)
                    ->where('statut', Periode::STATUT_ACTIVE)
                    ->update(['statut' => Periode::STATUT_CLOTUREE]);
            }

            if ($updates !== []) {
                $period->update($updates);
            }
        });

        return ApiResponse::success(new PeriodResource($period->refresh()));
    }
}
