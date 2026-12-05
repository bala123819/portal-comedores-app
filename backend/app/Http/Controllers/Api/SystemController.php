<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SystemController extends Controller
{
    /** GET /health — público, sin envoltorio. */
    public function health(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'timestamp' => now()->toJSON(),
            'version' => config('app.api_version'),
            'realtime' => ['socket_url' => config('app.url')],
        ]);
    }

    /** GET /capabilities — módulos y permisos del usuario autenticado. */
    public function capabilities(Request $request): JsonResponse
    {
        return $this->ok([
            'modules' => ['org_portal', 'notifications', 'families', 'contacts', 'interactions', 'distributions', 'received', 'mermas', 'programs'],
            'permissions' => $request->user()->permissions ?? [],
            'rate_limits' => ['general' => 60, 'auth' => 10],
        ]);
    }
}
