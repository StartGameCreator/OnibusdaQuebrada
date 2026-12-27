<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Company\Enums\MemberPosition;
use App\Domains\Company\Enums\MemberStatus;
use App\Domains\Company\Models\Company;
use App\Domains\Company\Models\CompanyMember;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Identity\Models\ConnectLink;
use App\Domains\Tracking\Models\OperationalSession;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class AccountController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** GET /api/v1/me */
    public function me(Request $request): UserResource
    {
        return new UserResource($request->user()->load('roles'));
    }

    /** PUT /api/v1/me/profile — completar perfil */
    public function updateProfile(Request $request): UserResource
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:20'],
            'requested_profile' => ['required', Rule::in(array_map(fn ($r) => $r->value, RoleSlug::selfRequestable()))],
            'municipality_id' => ['required', 'integer', 'exists:municipalities,id'],
            'administrative_region_id' => [
                'nullable',
                'integer', Rule::exists('administrative_regions', 'id')->where('municipality_id', $request->integer('municipality_id')),
            ],
        ]);

        $user = $request->user();
        $user->fill($data);
        $user->profile_completed_at ??= now();
        $user->save();

        return new UserResource($user->load('roles'));
    }

    /** POST /api/v1/me/memberships — solicitar vínculo com empresa (fica pendente) */
    public function requestMembership(Request $request): JsonResponse
    {
        if ($request->filled('invite_code')) {
            $company = Company::where('invite_code', strtoupper(trim((string) $request->input('invite_code'))))->first();
            if (! $company) {
                return response()->json(['error' => 'invalid_invite_code', 'message' => 'Código de convite não encontrado. Confira com o gestor da empresa.'], 422);
            }
            $request->merge(['company_id' => $company->id]);
        }

        $data = $request->validate([
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'position' => ['required', Rule::in([MemberPosition::Driver->value, MemberPosition::Conductor->value, MemberPosition::FleetManager->value, MemberPosition::Inspector->value])],
            'employee_code' => ['nullable', 'string', 'max:40'],
            'invite_code' => ['nullable', 'string', 'max:12'],
        ]);
        unset($data['invite_code']);

        $existing = CompanyMember::where('company_id', $data['company_id'])->where('user_id', $request->user()->id)->first();
        if ($existing && in_array($existing->status, [MemberStatus::Pending, MemberStatus::Approved], true)) {
            return response()->json(['error' => 'membership_exists', 'message' => 'Já existe um vínculo ou solicitação com esta empresa.'], 409);
        }

        $member = CompanyMember::updateOrCreate(
            ['company_id' => $data['company_id'], 'user_id' => $request->user()->id],
            [...$data, 'status' => MemberStatus::Pending, 'reviewed_by' => null, 'reviewed_at' => null, 'review_note' => null],
        );

        $this->audit->log('company.member.requested', $member, ['company' => Company::find($data['company_id'])?->trade_name]);

        return response()->json(['id' => $member->id, 'status' => $member->status->value, 'company' => Company::find($data['company_id'])?->trade_name], 201);
    }

    /** GET /api/v1/me/devices — tokens = dispositivos conectados */
    public function devices(Request $request): JsonResponse
    {
        $current = $request->user()->currentAccessToken()?->id;

        return response()->json([
            'data' => $request->user()->tokens()->latest('last_used_at')->get()->map(fn ($t) => [
                'id' => $t->id,
                'name' => $t->name,
                'last_used_at' => $t->last_used_at?->toIso8601String(),
                'created_at' => $t->created_at->toIso8601String(),
                'current' => $t->id === $current,
            ]),
        ]);
    }

    /** DELETE /api/v1/me/devices/{tokenId} — encerrar sessão remotamente */
    public function revokeDevice(Request $request, int $tokenId): Response
    {
        $deleted = $request->user()->tokens()->whereKey($tokenId)->delete();
        abort_unless($deleted, 404);
        $this->audit->log('identity.device.revoked', $request->user(), ['token_id' => $tokenId]);

        return response()->noContent();
    }

    /** POST /api/v1/auth/logout-all — login central (ADR-087): sai de todos os sites e aparelhos */
    public function logoutAll(Request $request): Response
    {
        $n = $request->user()->tokens()->delete();
        $this->audit->log('identity.logout_all', $request->user(), ['sessions' => $n]);

        return response()->noContent();
    }

    /** POST /api/v1/auth/logout */
    public function logout(Request $request): Response
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->noContent();
    }

    /** GET /api/v1/me/export — LGPD: exportação dos dados pessoais */
    public function export(Request $request): JsonResponse
    {
        $user = $request->user()->load('roles', 'memberships.company:id,trade_name');
        $this->audit->log('lgpd.export', $user);

        return response()->json([
            'generated_at' => now()->toIso8601String(),
            'profile' => array_merge($user->only(['name', 'email', 'avatar_url', 'requested_profile', 'municipality_id', 'created_at', 'last_login_at']), ['phone' => $user->phone]),
            'roles' => $user->roles->pluck('slug'),
            'memberships' => $user->memberships->map(fn ($m) => ['company' => $m->company?->trade_name, 'position' => $m->position->value, 'status' => $m->status->value]),
            'connections' => ConnectLink::where('user_id', $user->id)->get(['client', 'consented_at', 'last_used_at', 'revoked_at']),
            'operational_sessions' => OperationalSession::where('user_id', $user->id)
                ->get(['started_at', 'ended_at', 'vehicle_id', 'line_variant_id', 'shift']),
        ]);
    }

    /** DELETE /api/v1/me — LGPD: solicitação de exclusão (efetivada após revisão de obrigações legais) */
    public function requestDeletion(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->forceFill(['deletion_requested_at' => now()])->save();
        $this->audit->log('lgpd.deletion_requested', $user);

        return response()->json(['message' => 'Solicitação de exclusão registrada. Em 15 dias seus dados pessoais serão apagados e o que você publicou sairá do ar.'], 202);
    }
}
