<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use App\Models\PushSubscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Avisos del usuario. El listado usa paginación anidada (`data = { data, meta }`) y la suscripción es sólo Web Push.
 */
class NotificationController extends Controller
{
    /** GET /notifications?unread */
    public function index(Request $request): JsonResponse
    {
        $q = $request->user()->appNotifications();
        if ($request->query('unread') === 'true') {
            $q->whereNull('read_at');
        }
        [, , $slice, $meta] = $this->slice($q->get(), $request, 20);

        return $this->ok([
            'data' => NotificationResource::collection($slice->values())->resolve(),
            'meta' => $meta + ['unread_count' => $this->unread($request)],
        ]);
    }

    /** GET /notifications/unread-count */
    public function unreadCount(Request $request): JsonResponse
    {
        return $this->ok(['count' => $this->unread($request)]);
    }

    /** POST /notifications/test — crea un aviso de prueba en la propia bandeja. */
    public function test(Request $request): JsonResponse
    {
        $n = $request->user()->appNotifications()->create([
            'type' => 'sistema',
            'title' => 'Notificación de Prueba',
            'body' => '¡Las notificaciones están funcionando correctamente!',
            'data' => ['test' => true],
            'action_url' => '/notifications',
            'icon' => '/icons/notification-default.png',
        ]);

        return $this->ok(['message' => 'Notificación de prueba enviada', 'notification' => (new NotificationResource($n))->resolve()]);
    }

    /** POST /notifications/{id}/read */
    public function markRead(Request $request, string $notification): JsonResponse
    {
        $n = $request->user()->appNotifications()->find($notification);
        if (! $n) {
            return $this->fail(404, 'Notificación no encontrada');
        }
        $n->read_at ??= now();
        $n->save();

        return $this->ok(new NotificationResource($n));
    }

    /** POST /notifications/read-all */
    public function markAllRead(Request $request): JsonResponse
    {
        $marked = $request->user()->appNotifications()->whereNull('read_at')->update(['read_at' => now()]);

        return $this->ok(['marked_count' => $marked, 'unread_count' => 0]);
    }

    /** DELETE /notifications/{id} */
    public function destroy(Request $request, string $notification): JsonResponse
    {
        $n = $request->user()->appNotifications()->find($notification);
        if (! $n) {
            return $this->fail(404, 'Notificación no encontrada');
        }
        $n->delete();

        return $this->ok(['message' => 'Notificación eliminada', 'unread_count' => $this->unread($request)]);
    }

    /** DELETE /notifications — vacía la bandeja. */
    public function destroyAll(Request $request): JsonResponse
    {
        $deleted = $request->user()->appNotifications()->delete();

        return $this->ok(['deleted_count' => $deleted, 'unread_count' => 0]);
    }

    /** POST /notifications/subscribe — suscripción Web Push (endpoint + keys). */
    public function subscribe(Request $request): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'url', 'max:2000'],
            'keys.p256dh' => ['required', 'string'],
            'keys.auth' => ['required', 'string'],
        ]);
        $sub = $request->user()->hasMany(PushSubscription::class)->updateOrCreate(
            ['endpoint' => $data['endpoint']],
            ['p256dh' => $data['keys']['p256dh'], 'auth' => $data['keys']['auth'], 'user_agent' => substr((string) $request->userAgent(), 0, 255)],
        );

        return $this->ok(['message' => 'Suscripción registrada', 'subscription_id' => $sub->id], 201);
    }

    /** POST /notifications/unsubscribe */
    public function unsubscribe(Request $request): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'string']]);
        $request->user()->hasMany(PushSubscription::class)->where('endpoint', $data['endpoint'])->delete();

        return $this->ok(['message' => 'Suscripción cancelada']);
    }

    private function unread(Request $request): int
    {
        return $request->user()->appNotifications()->whereNull('read_at')->count();
    }
}
