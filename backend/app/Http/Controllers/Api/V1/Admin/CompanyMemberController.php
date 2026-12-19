<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Company\Enums\MemberPosition;
use App\Domains\Company\Enums\MemberStatus;
use App\Domains\Company\Models\Company;
use App\Domains\Company\Models\CompanyMember;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Identity\Models\Role;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CompanyMemberController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** GET /api/v1/admin/companies/{company}/members?status=pending */
    public function index(Request $request, Company $company): JsonResponse
    {
        $this->authorize('manageMembers', $company);

        $members = $company->members()
            ->with('user:id,name,email,avatar_url')
            ->when($request->filled('status'), fn ($q) => $q->where('status', (string) $request->input('status')))
            ->latest()
            ->paginate(50);

        return response()->json($members);
    }

    /** PATCH /api/v1/admin/companies/{company}/members/{member} — aprovar, rejeitar ou revogar vínculo */
    public function review(Request $request, Company $company, CompanyMember $member): JsonResponse
    {
        $this->authorize('manageMembers', $company);
        abort_unless($member->company_id === $company->id, 404);

        $data = $request->validate([
            'status' => ['required', Rule::in([MemberStatus::Approved->value, MemberStatus::Rejected->value, MemberStatus::Revoked->value])],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        abort_if($member->user_id === $request->user()->id, 422, 'Você não pode aprovar o próprio vínculo.');

        $member->update([
            'status' => $data['status'],
            'review_note' => $data['note'] ?? null,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        $this->syncRole($member);
        $this->audit->log('company.member.'.$data['status'], $member, ['company_id' => $company->id]);

        return response()->json(['data' => $member->fresh('user:id,name')]);
    }

    /** Concede (ou retira) o papel global correspondente ao cargo aprovado. */
    private function syncRole(CompanyMember $member): void
    {
        $slug = match ($member->position) {
            MemberPosition::Driver => RoleSlug::Driver,
            MemberPosition::Conductor => RoleSlug::Conductor,
            MemberPosition::FleetManager => RoleSlug::FleetManager,
            MemberPosition::Inspector => RoleSlug::Inspector,
            MemberPosition::Owner => RoleSlug::TransportCompany,
        };
        $role = Role::where('slug', $slug->value)->firstOrFail();
        $user = $member->user;

        if ($member->status === MemberStatus::Approved) {
            $user->roles()->syncWithoutDetaching([$role->id]);

            return;
        }

        $stillHasApproved = CompanyMember::where('user_id', $user->id)
            ->where('position', $member->position->value)
            ->where('status', MemberStatus::Approved->value)
            ->exists();

        if (! $stillHasApproved) {
            $user->roles()->detach($role->id);
        }
    }
}
