<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\EnrollmentResource;
use App\Models\AffectationEnseignant;
use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Eleve;
use App\Models\Inscription;
use App\Services\InscriptionService;
use App\Services\NotificationUtilisateurService;
use App\Support\ApiException;
use App\Support\ApiMapper;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EnrollmentController extends Controller
{
    public function store(Request $request, InscriptionService $service): JsonResponse
    {
        $actor = ApiMapper::requirePermission($request->user(), 'gerer inscriptions');

        $validated = $request->validate([
            'student_id' => ['required', 'integer', 'exists:eleves,id'],
            'academic_year_id' => ['required', 'integer', 'exists:annees_scolaires,id'],
            'classroom_id' => ['required', 'integer', 'exists:classes,id'],
        ]);

        $student = Eleve::query()->findOrFail((int) $validated['student_id']);
        $year = AnneeScolaire::query()->findOrFail((int) $validated['academic_year_id']);
        $classroom = Classe::query()->findOrFail((int) $validated['classroom_id']);

        $enrollment = $service->inscrire($student, $year, $classroom, $actor)
            ->load(['anneeScolaire', 'classe.niveau']);

        return ApiResponse::success(new EnrollmentResource($enrollment), 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        ApiMapper::requirePermission($request->user(), 'gerer inscriptions');

        $enrollment = Inscription::query()->findOrFail($id);

        $validated = $request->validate([
            'classroom_id' => ['required', 'integer', 'exists:classes,id'],
        ]);

        $newClass = Classe::query()->findOrFail((int) $validated['classroom_id']);

        if ($newClass->annee_scolaire_id !== $enrollment->annee_scolaire_id) {
            throw new ApiException('CONFLICT', 'La nouvelle classe doit appartenir à la même année scolaire.', 409);
        }

        $enrollment->update(['classe_id' => $newClass->id]);

        return ApiResponse::success(new EnrollmentResource($enrollment->refresh()->load(['anneeScolaire', 'classe.niveau'])));
    }

    public function deactivate(
        Request $request,
        int $id,
        InscriptionService $service,
        NotificationUtilisateurService $notificationService,
    ): JsonResponse {
        $actor = ApiMapper::requirePermission($request->user(), 'gerer inscriptions');

        $enrollment = Inscription::query()->with(['eleve', 'classe'])->findOrFail($id);

        $validated = $request->validate([
            'reason' => ['required', 'in:absent_at_start,left_school,transferred,other'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $updated = $service->changerStatut(
            $enrollment,
            Inscription::STATUT_INACTIVE,
            $actor,
            $validated['reason'],
        );

        // Informer les enseignants affectés à cette classe
        $teacherIds = AffectationEnseignant::query()
            ->where('classe_id', $enrollment->classe_id)
            ->with('enseignant')
            ->get()
            ->pluck('enseignant')
            ->filter()
            ->unique('id');

        foreach ($teacherIds as $teacher) {
            $notificationService->envoyer(
                $teacher,
                'student_deactivated',
                'Élève désactivé',
                sprintf(
                    '%s %s (%s) a été marqué inactif.',
                    $enrollment->eleve?->prenom ?? '',
                    $enrollment->eleve?->nom ?? '',
                    $enrollment->classe?->nom ?? '',
                ),
                [
                    'student_id' => $enrollment->eleve_id,
                    'enrollment_id' => $enrollment->id,
                    'classroom_id' => $enrollment->classe_id,
                    'reason' => $validated['reason'],
                ],
                "student_deactivated:{$enrollment->id}:{$updated->statut_modifie_le?->timestamp}",
            );
        }

        return ApiResponse::success(new EnrollmentResource($updated->load(['anneeScolaire', 'classe.niveau'])));
    }

    public function reactivate(Request $request, int $id, InscriptionService $service): JsonResponse
    {
        $actor = ApiMapper::requirePermission($request->user(), 'gerer inscriptions');

        $enrollment = Inscription::query()->findOrFail($id);

        $updated = $service->changerStatut($enrollment, Inscription::STATUT_ACTIVE, $actor, null);

        return ApiResponse::success(new EnrollmentResource($updated->load(['anneeScolaire', 'classe.niveau'])));
    }
}
