<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Administration\Services\PrepublishModeration;
use App\Domains\Identity\Enums\RoleSlug;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Liga e desliga a análise antes de ir ao ar, por setor. Só o superadmin; cada mudança vai para a auditoria. */
class ModerationSettingsController extends Controller
{
    public function __construct(private readonly PrepublishModeration $moderation, private readonly AuditLogger $audit) {}

    private function guard(Request $r): void
    {
        abort_unless($r->user()->hasRole(RoleSlug::SuperAdmin), 403, 'Só o superadministrador liga ou desliga a moderação.');
    }

    /** GET /admin/moderacao-previa */
    public function show(Request $r): JsonResponse
    {
        $this->guard($r);

        return response()->json(['data' => $this->moderation->describe()]);
    }

    /** PUT /admin/moderacao-previa {sector, enabled} — ao desligar, o que estava esperando vai ao ar. */
    public function update(Request $r): JsonResponse
    {
        $this->guard($r);
        $d = $r->validate(['sector' => ['required', 'string', Rule::in(array_keys(PrepublishModeration::SECTORS))], 'enabled' => ['required', 'boolean']]);
        $released = $this->moderation->set($d['sector'], (bool) $d['enabled'], $r->user()->id);
        $this->audit->log('moderation.prepublish.'.($d['enabled'] ? 'enabled' : 'disabled'), null, ['sector' => $d['sector'], 'released' => $released]);

        return response()->json(['data' => $this->moderation->describe(), 'meta' => ['released' => $released]]);
    }
}
