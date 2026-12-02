<?php

namespace App\Http\Api;

use Illuminate\Http\JsonResponse;

/** Every API error has this one shape: {"error": {"code": "...", "message": "...", "fields": {...}}}. */
final class ApiError
{
    public static function response(int $status, string $code, string $message, array $fields = [], array $headers = []): JsonResponse
    {
        $error = ['code' => $code, 'message' => $message];
        if ($fields !== []) {
            $error['fields'] = $fields;
        }

        return response()->json(['error' => $error], $status, $headers);
    }
}
