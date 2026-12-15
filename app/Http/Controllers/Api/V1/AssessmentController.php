<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AssessmentDetailResource;
use App\Http\Resources\AssessmentResource;
use App\Models\Classe;
use App\Models\Evaluation;
use App\Models\Inscription;
use App\Models\Matiere;
use App\Models\Note;
use App\Models\Periode;
use App\Models\TuteurLegal;
use App\Models\Utilisateur;
use App\Services\EvaluationNoteService;
use App\Services\NotificationUtilisateurService;
use App\Support\ApiException;
use App\Support\ApiMapper;
use App\Support\ApiResponse;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class AssessmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var Utilisateur $user */
        $user = $request->user();

        $query = Evaluation::query()
            ->with(['classe', 'matiere', 'periode', 'enseignant', 'notes'])
            ->orderByDesc('date_evaluation')
            ->orderByDesc('id');

        if ($user->apiRole() === 'teacher') {
            $query->where('enseignant_id', $user->id);
        } elseif ($user->apiRole() !== 'admin') {
            throw new AuthorizationException('Action non autorisée.');
        }

        if ($request->filled('classroom_id')) {
            $query->where('classe_id', (int) $request->query('classroom_id'));
        }
        if ($request->filled('subject_id')) {
            $query->where('matiere_id', (int) $request->query('subject_id'));
        }
        if ($request->filled('period_id')) {
            $query->where('periode_id', (int) $request->query('period_id'));
        }
        if ($request->filled('teacher_id') && $user->apiRole() === 'admin') {
            $query->where('enseignant_id', (int) $request->query('teacher_id'));
        }
        if ($request->filled('status')) {
            $query->where('statut', ApiMapper::assessmentStatusFromApi((string) $request->query('status')));
        }

        $paginator = $query->paginate(
            ApiResponse::resolvePerPage($request),
            ['*'],
            'page',
            ApiResponse::resolvePage($request),
        );

        return ApiResponse::paginated($paginator, AssessmentResource::class);
    }

    public function store(Request $request, EvaluationNoteService $service): JsonResponse
    {
        $actor = ApiMapper::requirePermission($request->user(), 'creer evaluations');

        $validated = $request->validate([
            'classroom_id' => ['required', 'integer', 'exists:classes,id'],
            'subject_id' => ['required', 'integer', 'exists:matieres,id'],
            'period_id' => ['required', 'integer', 'exists:periodes,id'],
            'type' => ['required', 'in:interrogation,devoir,composition'],
            'title' => ['required', 'string', 'max:150'],
            'date' => ['required', 'date'],
        ]);

        $classe = Classe::query()->findOrFail((int) $validated['classroom_id']);
        $matiere = Matiere::query()->findOrFail((int) $validated['subject_id']);
        $periode = Periode::query()->findOrFail((int) $validated['period_id']);

        if ($periode->statut === Periode::STATUT_CLOTUREE) {
            throw new ApiException('PERIOD_CLOSED', 'Impossible de créer une évaluation sur un trimestre clôturé.', 409);
        }

        $evaluation = $service->creerEvaluation(
            $classe,
            $matiere,
            $periode,
            $actor,
            $validated['type'],
            trim($validated['title']),
            Carbon::parse($validated['date']),
        )->load(['classe', 'matiere', 'periode', 'enseignant', 'notes']);

        return ApiResponse::success(new AssessmentResource($evaluation), 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        /** @var Utilisateur $user */
        $user = $request->user();
        $evaluation = Evaluation::query()
            ->with(['classe', 'matiere', 'periode', 'enseignant', 'notes'])
            ->findOrFail($id);

        if ($user->apiRole() !== 'admin' && $evaluation->enseignant_id !== $user->id) {
            throw new AuthorizationException("Vous n'avez pas accès à cette évaluation.");
        }

        return ApiResponse::success(new AssessmentDetailResource($evaluation));
    }

    public function update(Request $request, int $id): JsonResponse
    {
        /** @var Utilisateur $user */
        $user = $request->user();
        $evaluation = Evaluation::query()->findOrFail($id);

        if ($user->apiRole() !== 'admin' && $evaluation->enseignant_id !== $user->id) {
            throw new AuthorizationException("Vous n'êtes pas autorisé à modifier cette évaluation.");
        }

        if ($evaluation->statut !== Evaluation::STATUT_BROUILLON && $user->apiRole() !== 'admin') {
            throw new ApiException('ASSESSMENT_LOCKED', 'Cette évaluation est verrouillée.', 409);
        }

        $validated = $request->validate([
            'type' => ['sometimes', 'in:interrogation,devoir,composition'],
            'title' => ['sometimes', 'string', 'max:150'],
            'date' => ['sometimes', 'date'],
        ]);

        $updates = [];
        if (array_key_exists('type', $validated)) {
            $updates['type'] = $validated['type'];
        }
        if (array_key_exists('title', $validated)) {
            $updates['titre'] = trim($validated['title']);
        }
        if (array_key_exists('date', $validated)) {
            $updates['date_evaluation'] = $validated['date'];
        }

        if ($updates !== []) {
            $evaluation->update($updates);
        }

        return ApiResponse::success(new AssessmentResource($evaluation->refresh()->load(['classe', 'matiere', 'periode', 'enseignant', 'notes'])));
    }

    public function destroy(Request $request, int $id): Response
    {
        /** @var Utilisateur $user */
        $user = $request->user();
        $evaluation = Evaluation::query()->findOrFail($id);

        if ($user->apiRole() !== 'admin' && $evaluation->enseignant_id !== $user->id) {
            throw new AuthorizationException("Vous n'êtes pas autorisé à supprimer cette évaluation.");
        }

        if ($evaluation->statut !== Evaluation::STATUT_BROUILLON) {
            throw new ApiException('ASSESSMENT_LOCKED', 'Seul un brouillon peut être supprimé.', 409);
        }

        $evaluation->delete();

        return response()->noContent();
    }

    public function saveGrades(Request $request, int $id, EvaluationNoteService $service): JsonResponse
    {
        /** @var Utilisateur $user */
        $user = $request->user();
        $evaluation = Evaluation::query()->with('periode')->findOrFail($id);

        $isOwner = $evaluation->enseignant_id === $user->id;
        $canConfirm = $user->hasPermissionTo('confirmer notes');

        if (! $isOwner && ! $canConfirm) {
            throw new AuthorizationException("Vous n'êtes pas autorisé à saisir les notes de cette évaluation.");
        }

        $validated = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'grades' => ['required', 'array'],
            'grades.*.enrollment_id' => ['required', 'integer', 'exists:inscriptions,id'],
            'grades.*.value' => ['nullable', 'numeric', 'min:0', 'max:20'],
            'grades.*.is_absent' => ['sometimes', 'boolean'],
            'grades.*.comment' => ['nullable', 'string', 'max:500'],
        ]);

        if ((int) $validated['version'] !== (int) $evaluation->version) {
            throw new ApiException(
                'CONFLICT',
                'Cette évaluation a été modifiée par ailleurs. Veuillez recharger la page.',
                409,
            );
        }

        if ($evaluation->statut === Evaluation::STATUT_CONFIRMEE) {
            throw new ApiException('ASSESSMENT_LOCKED', 'Impossible de modifier une évaluation confirmée. Rouvrez-la d’abord.', 409);
        }

        if ($evaluation->statut === Evaluation::STATUT_SOUMISE && ! $canConfirm) {
            throw new ApiException('ASSESSMENT_LOCKED', 'Cette évaluation a déjà été soumise et est verrouillée.', 409);
        }

        DB::transaction(function () use ($evaluation, $validated, $service, $user, $canConfirm): void {
            foreach ($validated['grades'] as $entry) {
                $inscription = Inscription::query()->findOrFail((int) $entry['enrollment_id']);
                $isAbsent = (bool) ($entry['is_absent'] ?? false);
                $value = $isAbsent ? null : ($entry['value'] !== null ? (float) $entry['value'] : null);
                $comment = $entry['comment'] ?? null;

                if ($evaluation->statut === Evaluation::STATUT_BROUILLON) {
                    $service->saisirNote($evaluation, $inscription, $value, $isAbsent, $comment, false, 0, 20, $user);
                } elseif ($evaluation->statut === Evaluation::STATUT_SOUMISE && $canConfirm) {
                    if ($inscription->classe_id !== $evaluation->classe_id) {
                        throw new ApiException('CONFLICT', "L'inscription ne correspond pas à la classe de l'évaluation.", 409);
                    }

                    Note::query()->updateOrCreate(
                        [
                            'evaluation_id' => $evaluation->id,
                            'inscription_id' => $inscription->id,
                        ],
                        [
                            'valeur' => $value,
                            'est_absent' => $isAbsent,
                            'commentaire' => $comment,
                            'necessite_verification' => false,
                        ],
                    );
                }
            }

            $evaluation->increment('version');
        });

        $evaluation->refresh()->load(['classe', 'matiere', 'periode', 'enseignant', 'notes']);

        return ApiResponse::success(new AssessmentDetailResource($evaluation));
    }

    public function submit(
        Request $request,
        int $id,
        EvaluationNoteService $service,
        NotificationUtilisateurService $notificationService,
    ): JsonResponse {
        /** @var Utilisateur $user */
        $user = $request->user();
        $evaluation = Evaluation::query()->with(['classe', 'matiere', 'notes'])->findOrFail($id);

        $validated = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
        ]);

        if ((int) $validated['version'] !== (int) $evaluation->version) {
            throw new ApiException('CONFLICT', 'Version obsolète. Rechargez avant de soumettre.', 409);
        }

        $activeIds = Inscription::query()
            ->where('classe_id', $evaluation->classe_id)
            ->where('statut', Inscription::STATUT_ACTIVE)
            ->pluck('id');

        $filledIds = $evaluation->notes
            ->filter(fn (Note $n): bool => $n->est_absent || $n->valeur !== null)
            ->pluck('inscription_id');

        $missingCount = $activeIds->diff($filledIds)->count();
        if ($missingCount > 0) {
            throw new ApiException(
                'ASSESSMENT_INCOMPLETE',
                "Il manque {$missingCount} note(s) ou absence(s) avant de pouvoir soumettre le lot.",
                422,
                ['missing' => $missingCount],
            );
        }

        $submitted = $service->soumettre($evaluation, $user);

        // Notifier les administrateurs
        $admins = Utilisateur::query()
            ->whereHas('roles', fn ($q) => $q->whereIn('name', ['Administrateur', 'Responsable pédagogique']))
            ->actifs()
            ->get();

        foreach ($admins as $admin) {
            $notificationService->envoyer(
                $admin,
                'assessment_submitted',
                'Nouveau lot de notes à confirmer',
                sprintf(
                    '%s (%s · %s) a été soumis par %s.',
                    $submitted->titre,
                    $evaluation->classe?->nom ?? '',
                    $evaluation->matiere?->nom ?? '',
                    $user->nomComplet(),
                ),
                ['assessment_id' => $submitted->id],
                "assessment_submitted:{$submitted->id}:v{$submitted->version}",
            );
        }

        return ApiResponse::success(new AssessmentResource($submitted->load(['classe', 'matiere', 'periode', 'enseignant', 'notes'])));
    }

    public function confirm(
        Request $request,
        int $id,
        EvaluationNoteService $service,
        NotificationUtilisateurService $notificationService,
    ): JsonResponse {
        /** @var Utilisateur $user */
        $user = $request->user();
        $evaluation = Evaluation::query()->with(['classe', 'matiere', 'notes.inscription.eleve'])->findOrFail($id);

        $validated = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
        ]);

        if ((int) $validated['version'] !== (int) $evaluation->version) {
            throw new ApiException('CONFLICT', 'Version obsolète. Rechargez avant de confirmer.', 409);
        }

        $confirmed = $service->confirmer($evaluation, $user);

        // Notifier les parents liés aux élèves notés
        $eleveIds = $evaluation->notes
            ->map(fn (Note $n): ?int => $n->inscription?->eleve_id)
            ->filter()
            ->unique()
            ->values();

        if ($eleveIds->isNotEmpty()) {
            $tuteurs = TuteurLegal::query()
                ->whereIn('eleve_id', $eleveIds)
                ->with(['utilisateur', 'eleve'])
                ->get();

            foreach ($tuteurs as $tuteur) {
                if ($tuteur->utilisateur === null) {
                    continue;
                }
                $notificationService->envoyer(
                    $tuteur->utilisateur,
                    'grade_confirmed',
                    'Nouvelle note publiée',
                    sprintf(
                        'La note de %s (%s) pour %s %s est disponible.',
                        $evaluation->matiere?->nom ?? 'matière',
                        $confirmed->titre,
                        $tuteur->eleve?->prenom ?? '',
                        $tuteur->eleve?->nom ?? '',
                    ),
                    [
                        'assessment_id' => $confirmed->id,
                        'student_id' => $tuteur->eleve_id,
                    ],
                    "grade_confirmed:{$confirmed->id}:v{$confirmed->version}:s{$tuteur->eleve_id}",
                );
            }
        }

        return ApiResponse::success(new AssessmentResource($confirmed->load(['classe', 'matiere', 'periode', 'enseignant', 'notes'])));
    }

    public function reopen(Request $request, int $id, EvaluationNoteService $service): JsonResponse
    {
        /** @var Utilisateur $user */
        $user = $request->user();
        $evaluation = Evaluation::query()->findOrFail($id);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $reopened = $service->creerNouvelleVersion($evaluation, $user);

        activity()
            ->causedBy($user)
            ->performedOn($reopened)
            ->withProperties(['reason' => $validated['reason'], 'version' => $reopened->version])
            ->log('Réouverture évaluation : '.$validated['reason']);

        return ApiResponse::success(new AssessmentResource($reopened->load(['classe', 'matiere', 'periode', 'enseignant', 'notes'])));
    }
}
