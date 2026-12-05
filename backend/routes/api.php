<?php

/*
|--------------------------------------------------------------------------
| Rutas de la API (prefijo /api)
|--------------------------------------------------------------------------
| Las que consume la app Portal Comedores. Todas, salvo /health y /auth/login, piden
| `Authorization: Bearer <token>`; todo POST autenticado pide además `Idempotency-Key`.
| Límite: 60 pedidos por minuto por usuario (10 por minuto en el login).
*/

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\NutritionController;
use App\Http\Controllers\Api\ProgramController;
use App\Http\Controllers\Api\SystemController;
use App\Http\Controllers\Org\ContactController;
use App\Http\Controllers\Org\DistributionController;
use App\Http\Controllers\Org\FamilyController;
use App\Http\Controllers\Org\InteractionController;
use App\Http\Controllers\Org\MermaController;
use App\Http\Controllers\Org\ProfileController;
use App\Http\Controllers\Org\ReceivedController;
use App\Http\Middleware\IdempotencyKey;
use Illuminate\Support\Facades\Route;

// ─── Públicas ───────────────────────────────────────────────────────────────
Route::get('health', [SystemController::class, 'health']);
Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:auth');

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    // ─── Sesión (sin Idempotency-Key) ────────────────────────────────────────
    Route::prefix('auth')->controller(AuthController::class)->group(function () {
        Route::post('logout', 'logout');
        Route::post('refresh', 'refresh');
        Route::get('me', 'me');
        Route::put('profile', 'updateProfile');
        Route::put('password', 'changePassword');
    });

    Route::middleware(IdempotencyKey::class)->group(function () {
        Route::get('capabilities', [SystemController::class, 'capabilities']);

        // ─── Portal Organización: la organización es la del usuario ──────────
        Route::prefix('org')->group(function () {
            Route::controller(ProfileController::class)->group(function () {
                Route::get('profile', 'show');
                Route::put('profile', 'update');
                Route::get('stats', 'stats');
                Route::put('address', 'updateAddress');
                Route::get('social-data', 'socialData');
                Route::get('logistics', 'logistics');
                Route::put('logistics', 'updateLogistics');
                Route::get('documents', 'documents');
                Route::get('documents/{document}/download', 'downloadDocument')->whereUuid('document');
                Route::get('requirements', 'requirements');
            });

            Route::controller(MermaController::class)->group(function () {
                Route::get('mermas/available', 'available');
                Route::get('mermas/{merma}', 'show')->whereUuid('merma');
                Route::get('applications', 'applications');
                Route::post('applications', 'apply');
                Route::get('applications/{application}', 'application')->whereUuid('application');
                Route::delete('applications/{application}', 'cancelApplication')->whereUuid('application');
                Route::get('assignments', 'assignments');
                Route::get('assignments/{assignment}', 'assignment')->whereUuid('assignment');
                Route::post('assignments/{assignment}/confirm', 'confirm')->whereUuid('assignment');
                Route::post('assignments/{assignment}/start-transit', 'startTransit')->whereUuid('assignment');
                Route::post('assignments/{assignment}/complete', 'complete')->whereUuid('assignment');
                Route::post('assignments/{assignment}/cancel', 'cancel')->whereUuid('assignment');
            });

            Route::controller(FamilyController::class)->group(function () {
                Route::get('family-types', 'types');
                Route::get('families', 'index');
                Route::post('families', 'store');
                Route::get('families/demographics', 'demographics');
                Route::get('families/form-config', 'formConfig');
                Route::get('families/members/search', 'searchMember');
                Route::get('families/{family}', 'show')->whereUuid('family');
                Route::put('families/{family}', 'update')->whereUuid('family');
                Route::delete('families/{family}', 'destroy')->whereUuid('family');
                Route::get('families/{family}/members', 'members')->whereUuid('family');
                Route::post('families/{family}/members', 'addMember')->whereUuid('family');
                Route::put('families/{family}/members/{member}', 'updateMember')->whereUuid(['family', 'member']);
                Route::delete('families/{family}/members/{member}', 'removeMember')->whereUuid(['family', 'member']);
            });

            Route::controller(ContactController::class)->group(function () {
                Route::get('contacts', 'index');
                Route::post('contacts', 'store');
                Route::put('contacts/{contact}', 'update')->whereUuid('contact');
                Route::delete('contacts/{contact}', 'destroy')->whereUuid('contact');
            });

            Route::controller(InteractionController::class)->group(function () {
                Route::get('interactions', 'index');
                Route::post('interactions', 'store');
                Route::get('interactions/summary', 'summary');
                Route::get('interactions/{interaction}', 'show')->whereUuid('interaction');
            });

            Route::controller(DistributionController::class)->group(function () {
                Route::get('catalog', 'catalog');
                Route::get('quota', 'quota');
                Route::get('distributions', 'index');
                Route::post('distributions', 'store');
                Route::get('distributions/{distribution}', 'show')->whereUuid('distribution');
                Route::post('distributions/{distribution}/cancel', 'cancel')->whereUuid('distribution');
                Route::get('distributions/{distribution}/receipt', 'receipt')->whereUuid('distribution');
            });

            Route::get('received', [ReceivedController::class, 'index']);
            Route::get('nutrition', [ReceivedController::class, 'nutrition']);
        });

        // ─── Quién retira una merma asignada ────────────────────────────────
        Route::controller(MermaController::class)->group(function () {
            Route::get('assignments/{assignment}/eligible-contacts', 'eligibleContacts')->whereUuid('assignment');
            Route::get('assignments/{assignment}/pickers', 'pickers')->whereUuid('assignment');
            Route::post('assignments/{assignment}/pickers', 'declarePicker')->whereUuid('assignment');
            Route::delete('pickers/{picker}', 'removePicker')->whereUuid('picker');
        });

        // ─── Nutrición ──────────────────────────────────────────────────────
        Route::controller(NutritionController::class)->group(function () {
            Route::get('nutritional-groups', 'groups');
            Route::get('nutrition/merma/{merma}/summary', 'mermaSummary')->whereUuid('merma');
            Route::get('unified-products/search', 'searchProducts');
            Route::get('unified-products/{product}', 'product')->whereUuid('product');
        });

        // ─── Avisos ─────────────────────────────────────────────────────────
        Route::prefix('notifications')->controller(NotificationController::class)->group(function () {
            Route::get('/', 'index');
            Route::delete('/', 'destroyAll');
            Route::get('unread-count', 'unreadCount');
            Route::post('test', 'test');
            Route::post('read-all', 'markAllRead');
            Route::post('subscribe', 'subscribe');
            Route::post('unsubscribe', 'unsubscribe');
            Route::post('{notification}/read', 'markRead')->whereUuid('notification');
            Route::delete('{notification}', 'destroy')->whereUuid('notification');
        });

        // ─── Programas y jornadas ───────────────────────────────────────────
        Route::controller(ProgramController::class)->group(function () {
            Route::get('programs', 'index');
            Route::get('programs/{program}/trainings', 'trainings')->whereUuid('program');
            Route::get('collection-sessions', 'sessions');
            Route::put('collection-sessions/{session}/confirm', 'confirmSession')->whereUuid('session');
            Route::get('organizations/{organization}/collection-commitments', 'collectionCommitments')->whereUuid('organization');
        });
    });
});
