<?php

use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // API sólo con tokens Bearer: nunca redirige a una pantalla de login
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Todos los errores de la API salen con el envoltorio `{ success: false, message, errors? }`
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*'));

        $fail = fn (int $status, string $message, array $extra = []) => response()->json(['success' => false, 'message' => $message] + $extra, $status);

        $exceptions->render(function (ValidationException $e, Request $request) use ($fail) {
            if ($request->is('api/*')) {
                $errors = $e->errors();
                $first = reset($errors)[0] ?? 'Revisá los datos enviados.';
                $more = count($errors) - 1;

                return $fail(422, $more > 0 ? "{$first} (and {$more} more ".($more === 1 ? 'error' : 'errors').')' : $first, ['errors' => $errors]);
            }
        });
        $exceptions->render(function (AuthenticationException $e, Request $request) use ($fail) {
            if ($request->is('api/*')) {
                return $fail(401, 'No autenticado');
            }
        });
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) use ($fail) {
            if ($request->is('api/*')) {
                $retry = (int) ($e->getHeaders()['Retry-After'] ?? 60);

                return $fail(429, 'Hiciste muchos pedidos seguidos. Esperá un momento.', ['retry_after' => $retry])
                    ->withHeaders($e->getHeaders());
            }
        });
        $exceptions->render(function (NotFoundHttpException|ModelNotFoundException|MethodNotAllowedHttpException $e, Request $request) use ($fail) {
            if ($request->is('api/*')) {
                return $fail(404, 'Ruta no encontrada');
            }
        });
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) use ($fail) {
            if ($request->is('api/*')) {
                return $fail($e->getStatusCode(), $e->getMessage() ?: 'Error');
            }
        });
        $exceptions->render(function (Throwable $e, Request $request) use ($fail) {
            if ($request->is('api/*') && ! config('app.debug')) {
                return $fail(500, 'Error interno del servidor');
            }
        });
    })->create();
