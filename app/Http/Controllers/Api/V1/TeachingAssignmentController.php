<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\TeachingAssignmentResource;
use App\Models\AffectationEnseignant;
use App\Models\Classe;
use App\Models\Matiere;
use App\Models\Utilisateur;
use App\Services\AffectationService;
use App\Support\ApiMapper;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TeachingAssignmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = AffectationEnseignant::query()
            ->with(['enseignant', 'classe.niveau', 'matiere'])
            ->orderByDesc('id');

        if ($request->filled('teacher_id')) {
            $query->where('enseignant_id', (int) $request->query('teacher_id'));
        }
        if ($request->filled('classroom_id')) {
            $query->where('classe_id', (int) $request->query('classroom_id'));
        }

        $paginator = $query->paginate(
            ApiResponse::resolvePerPage($request),
            ['*'],
            'page',
            ApiResponse::resolvePage($request),
        );

        return ApiResponse::paginated($paginator, TeachingAssignmentResource::class);
    }

    public function store(Request $request, AffectationService $service): JsonResponse
    {
        $actor = ApiMapper::requirePermission($request->user(), 'gerer enseignants');

        $validated = $request->validate([
            'teacher_id' => ['required', 'integer', 'exists:utilisateurs,id'],
            'classroom_id' => ['required', 'integer', 'exists:classes,id'],
            'subject_id' => ['required', 'integer', 'exists:matieres,id'],
        ]);

        $teacher = Utilisateur::query()->findOrFail((int) $validated['teacher_id']);
        $classroom = Classe::query()->findOrFail((int) $validated['classroom_id']);
        $subject = Matiere::query()->findOrFail((int) $validated['subject_id']);

        $assignment = $service->affecterEnseignant($teacher, $classroom, $subject, $actor)
            ->load(['enseignant', 'classe.niveau', 'matiere']);

        return ApiResponse::success(new TeachingAssignmentResource($assignment), 201);
    }

    public function destroy(Request $request, int $id): Response
    {
        ApiMapper::requirePermission($request->user(), 'gerer enseignants');

        $assignment = AffectationEnseignant::query()->findOrFail($id);
        $assignment->delete();

        return response()->noContent();
    }
}
