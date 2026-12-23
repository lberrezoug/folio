<?php

namespace App\Support\Api;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;

/**
 * Error format of the API: {"error": {"code": ..., "message": ...}}. Messages are in English.
 */
final class ApiResponse
{
    /**
     * @param  array<string, string>  $headers
     */
    public static function error(int $status, string $code, string $message, array $headers = []): JsonResponse
    {
        return new JsonResponse(['error' => ['code' => $code, 'message' => $message]], $status, $headers);
    }

    /**
     * @param  array<string, string>  $headers
     */
    public static function abort(int $status, string $code, string $message, array $headers = []): never
    {
        throw new HttpResponseException(self::error($status, $code, $message, $headers));
    }

    public static function notFound(): JsonResponse
    {
        return self::error(404, 'not_found', 'Not found.');
    }

    public static function tooManyRequests(int $seconds): JsonResponse
    {
        return self::error(429, 'too_many_requests', 'Too many requests.', ['Retry-After' => (string) $seconds]);
    }
}
