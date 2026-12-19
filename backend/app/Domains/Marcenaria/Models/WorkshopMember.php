<?php

namespace App\Domains\Marcenaria\Models;

use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Support\McCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkshopMember extends Model
{
    protected $table = 'mc_workshop_members';

    protected $fillable = ['workshop_id', 'user_id', 'role', 'profile_id', 'branch_ids', 'extra_permissions', 'status', 'invited_email', 'invite_token_hash', 'invite_expires_at'];

    protected $hidden = ['invite_token_hash'];

    protected function casts(): array
    {
        return ['extra_permissions' => 'array', 'branch_ids' => 'array', 'invite_expires_at' => 'datetime'];
    }

    public function workshop(): BelongsTo
    {
        return $this->belongsTo(Workshop::class, 'workshop_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(RoleProfile::class, 'profile_id');
    }

    /** Permissões-base: o perfil próprio da marcenaria, se houver (o dono sempre tem tudo); senão, as do papel. */
    private function base(): array
    {
        if ($this->role !== 'owner' && $this->profile_id && $this->profile && (int) $this->profile->workshop_id === (int) $this->workshop_id) {
            return $this->profile->permissions ?? [];
        }

        return McCatalog::PERMISSIONS[$this->role] ?? [];
    }

    public function can(string $permission): bool
    {
        $perms = [...$this->base(), ...($this->extra_permissions ?? [])];
        if (in_array('*', $perms, true) || in_array($permission, $perms, true)) {
            return true;
        }
        // "x.manage" inclui "x.view"
        if (str_ends_with($permission, '.view')) {
            return in_array(substr($permission, 0, -5).'.manage', $perms, true);
        }

        return false;
    }

    /** @return list<string> */
    public function permissions(): array
    {
        $perms = [...$this->base(), ...($this->extra_permissions ?? [])];

        return in_array('*', $perms, true) ? ['*'] : array_values(array_unique($perms));
    }
}
