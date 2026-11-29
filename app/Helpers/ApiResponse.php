<?php

namespace App\Helpers;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\ResourceCollection;

class ApiResponse
{
    /**
     * Format respons autentikasi (Login Berhasil - 200 OK)
     */
    public static function auth($user, $token, array $permissions = [], string $message = 'Login successful')
    {
        return response()->json([
            'success' => true,
            'code' => 200,
            'message' => $message,
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'nama' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                ],
                'authorization' => [
                    'access_token' => $token,
                    'token_type' => 'Bearer',
                    'expires_in' => 3600,
                    'permissions' => $permissions,
                ],
            ],
        ], 200);
    }

    /**
     * Format respons sukses data tunggal atau daftar (200 OK / 201 Created)
     */
    public static function success(mixed $data = null, string $message = 'Berhasil', int $code = 200): JsonResponse
    {
        if ($data instanceof LengthAwarePaginator) {
            return self::paginated($data, $message, $code);
        }

        if ($data instanceof ResourceCollection && $data->resource instanceof LengthAwarePaginator) {
            return self::paginatedCollection($data, $message, $code);
        }

        return new JsonResponse([
            'success' => true,
            'code' => $code,
            'message' => $message,
            'data' => $data,
        ], $code);
    }

    /**
     * Format respons sukses dengan metadata paginasi dan sumber data (200 OK)
     *
     * @param  array{total?: int, current_page?: int, last_page?: int, source?: string}  $meta
     */
    public static function successWithMeta(mixed $data, array $meta = [], string $message = 'Berhasil', int $code = 200): JsonResponse
    {
        $defaultMeta = [
            'total' => 0,
            'current_page' => 1,
            'last_page' => 1,
            'source' => 'siakre-api-akademik',
        ];

        return new JsonResponse([
            'success' => true,
            'code' => $code,
            'message' => $message,
            'data' => $data,
            'meta' => array_merge($defaultMeta, $meta),
        ], $code);
    }

    /**
     * Format respons sukses dengan paginasi (200 OK)
     */
    public static function paginated(LengthAwarePaginator $paginator, string $message = 'Berhasil', int $code = 200): JsonResponse
    {
        return new JsonResponse([
            'success' => true,
            'code' => $code,
            'message' => $message,
            'data' => $paginator->items(),
            'pagination' => [
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'next_page_url' => $paginator->nextPageUrl(),
                'prev_page_url' => $paginator->previousPageUrl(),
            ],
        ], $code);
    }

    /**
     * Format respons sukses koleksi dengan paginasi (200 OK)
     */
    public static function paginatedCollection(ResourceCollection $collection, string $message = 'Berhasil', int $code = 200): JsonResponse
    {
        /** @var LengthAwarePaginator $paginator */
        $paginator = $collection->resource;

        return new JsonResponse([
            'success' => true,
            'code' => $code,
            'message' => $message,
            'data' => $collection->resolve(),
            'pagination' => [
                'total' => $paginator->total(),
                'per_page' => $paginator->perPage(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'next_page_url' => $paginator->nextPageUrl(),
                'prev_page_url' => $paginator->previousPageUrl(),
            ],
        ], $code);
    }

    /**
     * Format respons error validasi (422 Unprocessable Entity)
     */
    public static function validationError(mixed $errors, string $message = 'Validation failed', int $code = 422): JsonResponse
    {
        return new JsonResponse([
            'success' => false,
            'code' => $code,
            'message' => $message,
            'errors' => $errors,
            'data' => null,
        ], $code);
    }

    /**
     * Format respons error umum (401 / 403 / 404 / 500)
     */
    public static function error(string $message = 'Terjadi kesalahan', int $code = 400, mixed $errors = null): JsonResponse
    {
        return new JsonResponse([
            'success' => false,
            'code' => $code,
            'message' => $message,
            'errors' => $errors,
            'data' => null,
        ], $code);
    }
}
