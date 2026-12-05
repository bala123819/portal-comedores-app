<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CollectionSessionResource;
use App\Http\Resources\ProgramResource;
use App\Http\Resources\TrainingResource;
use App\Models\CollectionSession;
use App\Models\Program;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Programas del Banco, capacitaciones y jornadas de recolección. */
class ProgramController extends Controller
{
    /** GET /programs */
    public function index(Request $request): JsonResponse
    {
        $programs = Program::where('tenant_id', $request->user()->tenant_id)->orderBy('name')->get();

        return $this->paginated($programs, $request, fn ($p) => (new ProgramResource($p))->resolve());
    }

    /** GET /programs/{id}/trainings */
    public function trainings(Request $request, string $program): JsonResponse
    {
        $p = Program::where('tenant_id', $request->user()->tenant_id)->find($program);
        if (! $p) {
            return $this->fail(404, 'Programa no encontrado');
        }

        return $this->paginated($p->trainings()->orderBy('scheduled_at')->get(), $request, fn ($t) => (new TrainingResource($t))->resolve());
    }

    /** GET /collection-sessions — las jornadas de la organización del usuario. */
    public function sessions(Request $request): JsonResponse
    {
        $sessions = CollectionSession::with('program')
            ->where('organization_id', $request->user()->organization_id)->orderBy('session_date')->get();

        return $this->paginated($sessions, $request, fn ($s) => (new CollectionSessionResource($s))->resolve());
    }

    /** PUT /collection-sessions/{id}/confirm — la organización confirma que va a asistir. */
    public function confirmSession(Request $request, string $session): JsonResponse
    {
        $s = CollectionSession::with('program')->where('organization_id', $request->user()->organization_id)->find($session);
        if (! $s) {
            return $this->fail(404, 'Jornada no encontrada');
        }
        if ($s->status !== 'programada') {
            return $this->fail(422, 'Sólo se puede confirmar una jornada programada.');
        }
        $s->update(['status' => 'confirmada']);

        return $this->ok(new CollectionSessionResource($s));
    }

    /** GET /organizations/{id}/collection-commitments?year — asistencia a jornadas en el año. */
    public function collectionCommitments(Request $request, string $organization): JsonResponse
    {
        if ($organization !== $request->user()->organization_id) {
            return $this->fail(403, 'No tenés permiso para ver esta organización.');
        }
        $year = (int) $request->query('year', now()->year);
        $sessions = CollectionSession::where('organization_id', $organization)->whereYear('session_date', $year)->get();

        return $this->ok([
            'year' => $year,
            'scheduled' => $sessions->count(),
            'attended' => $sessions->where('status', 'realizada')->count(),
            'no_show' => $sessions->where('status', 'ausente')->count(),
        ]);
    }
}
