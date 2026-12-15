<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\SubjectResource;
use App\Models\Matiere;
use App\Support\ApiMapper;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubjectController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $subjects = Matiere::query()->orderBy('nom')->get();

        return ApiResponse::success(
            $subjects->map(fn (Matiere $s): array => (new SubjectResource($s))->resolve($request))->values()->all(),
        );
    }

    public function store(Request $request): JsonResponse
    {
        ApiMapper::requirePermission($request->user(), 'gerer matieres');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:30', 'unique:matieres,code'],
        ]);

        $subject = Matiere::query()->create([
            'nom' => trim($validated['name']),
            'code' => strtoupper(trim($validated['code'])),
        ]);

        return ApiResponse::success(new SubjectResource($subject), 201);
    }
}
