<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PeriodResource;
use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Evaluation;
use App\Models\Inscription;
use App\Models\Periode;
use App\Support\ApiMapper;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminDashboardController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        ApiMapper::requireAdmin($request->user());

        $activeYear = AnneeScolaire::query()->active()->first();

        $assessmentsToConfirm = Evaluation::query()
            ->soumises()
            ->when(
                $activeYear !== null,
                fn ($q) => $q->whereHas('classe', fn ($c) => $c->where('annee_scolaire_id', $activeYear->id)),
            )
            ->count();

        $studentsActive = $activeYear !== null
            ? Inscription::query()
                ->where('annee_scolaire_id', $activeYear->id)
                ->where('statut', Inscription::STATUT_ACTIVE)
                ->count()
            : 0;

        $studentsInactive = $activeYear !== null
            ? Inscription::query()
                ->where('annee_scolaire_id', $activeYear->id)
                ->whereIn('statut', [Inscription::STATUT_INACTIVE, Inscription::STATUT_TRANSFEREE])
                ->count()
            : 0;

        $classroomsCount = $activeYear !== null
            ? Classe::query()->where('annee_scolaire_id', $activeYear->id)->count()
            : 0;

        $currentPeriod = $activeYear !== null
            ? Periode::query()
                ->where('annee_scolaire_id', $activeYear->id)
                ->where('statut', Periode::STATUT_ACTIVE)
                ->orderBy('ordre')
                ->first()
            : null;

        return ApiResponse::success([
            'assessments_to_confirm' => $assessmentsToConfirm,
            'students_active' => $studentsActive,
            'students_inactive' => $studentsInactive,
            'classrooms' => $classroomsCount,
            'current_period' => $currentPeriod !== null ? (new PeriodResource($currentPeriod))->resolve($request) : null,
        ]);
    }
}
