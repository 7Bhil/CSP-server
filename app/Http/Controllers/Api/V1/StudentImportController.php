<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Eleve;
use App\Services\InscriptionService;
use App\Support\ApiMapper;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StudentImportController extends Controller
{
    public function import(Request $request, InscriptionService $inscriptionService): JsonResponse
    {
        $actor = ApiMapper::requirePermission($request->user(), 'gerer eleves');

        $request->validate([
            'file' => ['required', 'file', 'max:5120'],
            'dry_run' => ['sometimes'],
        ]);

        $dryRun = filter_var($request->input('dry_run', true), FILTER_VALIDATE_BOOLEAN);
        $file = $request->file('file');
        $content = file_get_contents($file->getRealPath());
        $lines = preg_split('/\r\n|\r|\n/', trim((string) $content)) ?: [];

        if (count($lines) < 2) {
            return ApiResponse::success([
                'dry_run' => $dryRun,
                'created' => 0,
                'updated' => 0,
                'skipped' => 0,
                'errors' => [
                    ['row' => 1, 'field' => 'file', 'message' => 'Le fichier CSV est vide ou ne contient aucune ligne de données.'],
                ],
            ]);
        }

        $delimiter = str_contains($lines[0], ';') ? ';' : ',';
        $headers = array_map(
            fn (string $h): string => mb_strtolower(trim(ltrim($h, "\xEF\xBB\xBF"))),
            str_getcsv($lines[0], $delimiter),
        );

        $activeYear = AnneeScolaire::query()->active()->first();
        $classMap = $activeYear !== null
            ? Classe::query()
                ->where('annee_scolaire_id', $activeYear->id)
                ->get()
                ->keyBy(fn (Classe $c): string => mb_strtolower(trim($c->nom)))
            : collect();

        $created = 0;
        $updated = 0;
        $skipped = 0;
        $errors = [];

        $process = function () use ($lines, $delimiter, $headers, $activeYear, $classMap, $dryRun, $inscriptionService, $actor, &$created, &$updated, &$skipped, &$errors): void {
            for ($i = 1; $i < count($lines); $i++) {
                $rowNumber = $i + 1;
                if (trim($lines[$i]) === '') {
                    continue;
                }

                $values = str_getcsv($lines[$i], $delimiter);
                $row = [];
                foreach ($headers as $idx => $key) {
                    $row[$key] = isset($values[$idx]) ? trim($values[$idx]) : '';
                }

                $firstName = $row['first_name'] ?? $row['prenom'] ?? '';
                $lastName = $row['last_name'] ?? $row['nom'] ?? '';
                $birthDate = $row['birth_date'] ?? $row['date_naissance'] ?? '';
                $sex = strtoupper($row['sex'] ?? $row['sexe'] ?? '');
                $matricule = strtoupper($row['matricule'] ?? '');
                $classroomName = mb_strtolower($row['classroom'] ?? $row['classe'] ?? '');

                if ($firstName === '' || $lastName === '') {
                    $errors[] = ['row' => $rowNumber, 'field' => 'name', 'message' => 'Prénom et nom obligatoires.'];
                    $skipped++;

                    continue;
                }

                if ($birthDate === '' || strtotime($birthDate) === false) {
                    $errors[] = ['row' => $rowNumber, 'field' => 'birth_date', 'message' => 'Date de naissance invalide.'];
                    $skipped++;

                    continue;
                }

                if (! in_array($sex, ['F', 'M'], true)) {
                    $errors[] = ['row' => $rowNumber, 'field' => 'sex', 'message' => 'Sexe attendu : F ou M.'];
                    $skipped++;

                    continue;
                }

                $classroom = $classroomName !== '' ? $classMap->get($classroomName) : null;
                if ($classroomName !== '' && $classroom === null) {
                    $errors[] = ['row' => $rowNumber, 'field' => 'classroom', 'message' => "Classe « {$classroomName} » introuvable dans l'année active."];
                    $skipped++;

                    continue;
                }

                $existing = $matricule !== '' ? Eleve::query()->where('matricule', $matricule)->first() : null;

                if ($existing !== null) {
                    $updated++;
                    if (! $dryRun) {
                        $existing->update([
                            'prenom' => $firstName,
                            'nom' => $lastName,
                            'date_naissance' => date('Y-m-d', strtotime($birthDate)),
                            'sexe' => $sex,
                        ]);
                    }
                } else {
                    $created++;
                    if (! $dryRun) {
                        $finalMatricule = $matricule !== '' ? $matricule : 'CSP-'.now()->format('Y').'-'.Str::upper(Str::random(4));
                        $eleve = Eleve::query()->create([
                            'matricule' => $finalMatricule,
                            'prenom' => $firstName,
                            'nom' => $lastName,
                            'date_naissance' => date('Y-m-d', strtotime($birthDate)),
                            'sexe' => $sex,
                        ]);

                        if ($classroom !== null && $activeYear !== null) {
                            $inscriptionService->inscrire($eleve, $activeYear, $classroom, $actor);
                        }
                    }
                }
            }
        };

        if ($dryRun) {
            $process();
        } else {
            DB::transaction($process);
        }

        return ApiResponse::success([
            'dry_run' => $dryRun,
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'errors' => $errors,
        ]);
    }
}
