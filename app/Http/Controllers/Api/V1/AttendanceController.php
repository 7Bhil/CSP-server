<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AbsenceRetard;
use App\Models\AffectationEnseignant;
use App\Models\TuteurLegal;
use App\Models\Utilisateur;
use App\Support\ApiDate;
use App\Support\ApiMapper;
use App\Support\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AttendanceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var Utilisateur $user */
        $user = $request->user();
        $role = $user->apiRole();

        $query = AbsenceRetard::query()
            ->with(['eleve', 'classe', 'enregistrePar'])
            ->orderByDesc('date_evenement')
            ->orderByDesc('id');

        if ($role === 'parent') {
            $childIds = TuteurLegal::query()
                ->where('utilisateur_id', $user->id)
                ->pluck('eleve_id');

            // Les parents ne voient que les absences/retards validés par l'administration
            $query->whereIn('eleve_id', $childIds)
                ->where('statut', AbsenceRetard::STATUT_VALIDATED);
        } elseif ($role === 'teacher') {
            $classIds = AffectationEnseignant::query()
                ->where('enseignant_id', $user->id)
                ->pluck('classe_id');

            $query->where(function ($sub) use ($classIds, $user): void {
                $sub->whereIn('classe_id', $classIds)
                    ->orWhere('enregistre_par', $user->id);
            });
        }

        if ($request->filled('status') && $role !== 'parent') {
            $query->where('statut', (string) $request->query('status'));
        }

        if ($request->filled('student_id')) {
            $query->where('eleve_id', (int) $request->query('student_id'));
        }

        $records = $query->limit(200)->get()->map(fn (AbsenceRetard $r): array => $this->formatRecord($r))->values()->all();

        return ApiResponse::success($records);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var Utilisateur $user */
        $user = $request->user();

        if (! in_array($user->apiRole(), ['teacher', 'admin'], true)) {
            throw new AuthorizationException("Seuls les enseignants et l'administration peuvent saisir une absence ou un retard.");
        }

        $validated = $request->validate([
            'student_id' => ['required', 'integer', 'exists:eleves,id'],
            'classroom_id' => ['required', 'integer', 'exists:classes,id'],
            'date' => ['required', 'date'],
            'type' => ['required', 'in:absence,retard'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $record = AbsenceRetard::query()->create([
            'eleve_id' => (int) $validated['student_id'],
            'classe_id' => (int) $validated['classroom_id'],
            'date_evenement' => $validated['date'],
            'type' => $validated['type'],
            'motif' => $validated['reason'] ?? null,
            'statut' => AbsenceRetard::STATUT_PENDING,
            'enregistre_par' => $user->id,
        ])->load(['eleve', 'classe', 'enregistrePar']);

        return ApiResponse::success($this->formatRecord($record), 201);
    }

    public function validateRecord(Request $request, int $id): JsonResponse
    {
        $actor = ApiMapper::requireAdmin($request->user());

        $record = AbsenceRetard::query()->findOrFail($id);
        $record->update([
            'statut' => AbsenceRetard::STATUT_VALIDATED,
            'valide_par' => $actor->id,
            'valide_le' => now(),
        ]);

        return ApiResponse::success($this->formatRecord($record->refresh()->load(['eleve', 'classe', 'enregistrePar'])));
    }

    /**
     * @return array<string, mixed>
     */
    private function formatRecord(AbsenceRetard $record): array
    {
        return [
            'id' => (int) $record->id,
            'student_id' => (int) $record->eleve_id,
            'student_name' => $record->eleve ? trim($record->eleve->prenom.' '.$record->eleve->nom) : '',
            'classroom_id' => (int) $record->classe_id,
            'classroom_name' => $record->classe?->nom ?? '',
            'date' => ApiDate::toDateString($record->date_evenement),
            'type' => $record->type,
            'reason' => $record->motif,
            'status' => $record->statut,
            'recorded_by' => $record->enregistrePar?->nomComplet() ?? '',
            'created_at' => ApiDate::toDateTimeString($record->created_at),
        ];
    }
}
