<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Todo POST autenticado necesita `Idempotency-Key`. Si el cliente reintenta con la misma clave,
 * se devuelve la respuesta guardada sin repetir la acción (no se duplican pedidos ni altas).
 * Las claves se guardan 24 h.
 */
class IdempotencyKey
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('POST')) {
            return $next($request);
        }

        $key = $request->header('Idempotency-Key');
        if (! $key) {
            return response()->json([
                'success' => false,
                'code' => 'IDEMPOTENCY_KEY_REQUIRED',
                'message' => 'Falta el header Idempotency-Key.',
            ], 400);
        }

        $scope = [
            'key' => substr($key, 0, 255),
            'user_id' => $request->user()?->getAuthIdentifier(),
            'method' => $request->method(),
            'path' => $request->path(),
        ];

        $saved = DB::table('idempotency_keys')->where($scope)->where('created_at', '>=', now()->subDay())->first();
        if ($saved) {
            return response($saved->response, $saved->status, ['Content-Type' => 'application/json', 'Idempotent-Replayed' => 'true']);
        }

        $response = $next($request);

        // Sólo se guardan las respuestas exitosas: un error se puede reintentar con la misma clave
        if ($response->isSuccessful()) {
            DB::table('idempotency_keys')->updateOrInsert($scope, [
                'status' => $response->getStatusCode(),
                'response' => $response->getContent(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $response;
    }
}
