<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ApiResponse
{
    public const DEFAULT_PER_PAGE = 20;

    public const MAX_PER_PAGE = 100;

    public const DEFAULT_PAGE = 1;

    public static function success(mixed $data, int $status = 200): JsonResponse
    {
        if ($data instanceof JsonResource) {
            $data = $data->resolve(request());
        }

        return response()->json(
            data: ['data' => $data],
            status: $status,
            options: JSON_UNESCAPED_UNICODE,
        );
    }

    /**
     * @param  class-string<JsonResource>  $resourceClass
     */
    public static function paginated(LengthAwarePaginator $paginator, string $resourceClass, int $status = 200): JsonResponse
    {
        $request = request();
        $items = array_map(
            fn (mixed $item): array => (new $resourceClass($item))->resolve($request),
            $paginator->items(),
        );

        return response()->json(
            data: [
                'data' => $items,
                'meta' => [
                    'page' => (int) $paginator->currentPage(),
                    'per_page' => min((int) $paginator->perPage(), self::MAX_PER_PAGE),
                    'total' => (int) $paginator->total(),
                    'last_page' => (int) $paginator->lastPage(),
                ],
            ],
            status: $status,
            options: JSON_UNESCAPED_UNICODE,
        );
    }

    /**
     * @param  array<string, mixed>|null  $details

     * @param  array<string, string|array<int, string>>  $headers
     */
    public static function error(
        string $code,
        string $message,
        ?array $details = null,
        int $status = 400,
        array $headers = [],
    ): JsonResponse {
        return response()->json(
            data: [
                'error' => [
                    'code' => $code,
                    'message' => $message,
                    'details' => $details,
                ],
            ],
            status: $status,
            headers: $headers,
            options: JSON_UNESCAPED_UNICODE,
        );
    }

    public static function resolvePerPage(?Request $request = null): int
    {
        $request ??= request();
        $perPage = (int) $request->query('per_page', self::DEFAULT_PER_PAGE);

        if ($perPage < 1) {
            return self::DEFAULT_PER_PAGE;
        }

        return min($perPage, self::MAX_PER_PAGE);
    }

    public static function resolvePage(?Request $request = null): int
    {
        $request ??= request();
        $page = (int) $request->query('page', self::DEFAULT_PAGE);

        return max($page, self::DEFAULT_PAGE);
    }
}
