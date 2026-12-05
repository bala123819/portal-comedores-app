<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * Base de todos los controladores. Toda respuesta usa el envoltorio de la API:
 * `{ success, data, meta?, message?, errors?, error_code? }`.
 */
abstract class Controller
{
    /** Respuesta exitosa. `$extra` va al mismo nivel que `data` (p. ej. `warnings`, `quota`). */
    protected function ok(mixed $data = null, int $status = 200, ?string $message = null, array $extra = []): JsonResponse
    {
        $body = ['success' => true];
        if ($message !== null) {
            $body['message'] = $message;
        }
        $body['data'] = $this->resolve($data);

        return response()->json($body + $extra, $status);
    }

    /** Sólo `{ success, message }`, sin `data` (logout, bajas). */
    protected function message(string $message, int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message], $status);
    }

    /** Error de validación o de regla de negocio. */
    protected function fail(int $status, string $message, ?array $errors = null, ?string $code = null, ?array $details = null): JsonResponse
    {
        $body = ['success' => false, 'message' => $message];
        if ($code !== null) {
            $body['error_code'] = $code;
        }
        if ($errors !== null) {
            $body['errors'] = $errors;
        }
        if ($details !== null) {
            $body['details'] = $details;
        }

        return response()->json($body, $status);
    }

    /** 422 con un solo campo: el mensaje general es el del campo (así responde la API). */
    protected function invalid(string $field, string $message): JsonResponse
    {
        return $this->fail(422, $message, [$field => [$message]]);
    }

    /**
     * Listado paginado con `meta = { current_page, last_page, per_page, total }`, afuera de `data`.
     *
     * @param  Collection<int, mixed>  $items
     */
    protected function paginated(Collection $items, Request $request, callable $map, int $defaultPerPage = 15): JsonResponse
    {
        [$page, $perPage, $slice, $meta] = $this->slice($items, $request, $defaultPerPage);

        return response()->json([
            'success' => true,
            'data' => $slice->map($map)->values()->all(),
            'meta' => $meta,
        ]);
    }

    /** @return array{0:int,1:int,2:Collection,3:array} */
    protected function slice(Collection $items, Request $request, int $defaultPerPage = 15): array
    {
        $perPage = max(1, min(100, (int) $request->query('per_page', $defaultPerPage)));
        $page = max(1, (int) $request->query('page', 1));
        $total = $items->count();

        return [$page, $perPage, $items->forPage($page, $perPage), [
            'current_page' => $page,
            'last_page' => max(1, (int) ceil($total / $perPage)),
            'per_page' => $perPage,
            'total' => $total,
        ]];
    }

    /** Organización del usuario autenticado: el portal nunca recibe el id por parámetro. */
    protected function org(Request $request): Organization
    {
        return $request->user()->organization ?? abort(403, 'El usuario no pertenece a ninguna organización.');
    }

    private function resolve(mixed $data): mixed
    {
        if ($data instanceof JsonResource) {
            return $data->resolve();
        }
        if ($data instanceof Collection) {
            return $data->map(fn ($d) => $this->resolve($d))->values()->all();
        }

        return $data;
    }
}
