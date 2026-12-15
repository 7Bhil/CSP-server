<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\LevelResource;
use App\Models\Niveau;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LevelController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $levels = Niveau::query()->ordonnes()->get();

        return ApiResponse::success(
            $levels->map(fn (Niveau $level): array => (new LevelResource($level))->resolve($request))->values()->all(),
        );
    }
}
