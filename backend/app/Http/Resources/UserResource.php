<?php

namespace App\Http\Resources;

use App\Domains\Identity\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'avatar_url' => $this->avatar_url,
            'requested_profile' => $this->requested_profile,
            'municipality_id' => $this->municipality_id,
            'administrative_region_id' => $this->administrative_region_id,
            'profile_completed' => $this->profile_completed_at !== null,
            'roles' => $this->roles->pluck('slug'),
            'memberships' => $this->memberships()->with('company:id,trade_name')->get()->map(fn ($m) => [
                'id' => $m->id,
                'company_id' => $m->company_id,
                'company_name' => $m->company?->trade_name,
                'position' => $m->position->value,
                'status' => $m->status->value,
            ]),
        ];
    }
}
