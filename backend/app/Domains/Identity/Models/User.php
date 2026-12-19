<?php

namespace App\Domains\Identity\Models;

use App\Domains\Company\Enums\MemberStatus;
use App\Domains\Company\Models\Company;
use App\Domains\Company\Models\CompanyMember;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Enums\RoleSlug;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'name', 'email', 'google_id', 'avatar_url', 'phone', 'requested_profile',
        'municipality_id', 'administrative_region_id', 'status', 'profile_completed_at', 'last_login_at',
    ];

    protected $hidden = ['password', 'remember_token', 'google_id', 'phone'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'profile_completed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'deletion_requested_at' => 'datetime',
            'chat_suspended_until' => 'datetime',
            'password' => 'hashed',
            'phone' => 'encrypted',
        ];
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class)->withPivot('municipality_id')->withTimestamps();
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(CompanyMember::class);
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public function hasRole(RoleSlug|string ...$roles): bool
    {
        $slugs = array_map(fn ($r) => $r instanceof RoleSlug ? $r->value : $r, $roles);

        return $this->roles->pluck('slug')->intersect($slugs)->isNotEmpty();
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(RoleSlug::SuperAdmin);
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        return $this->roles->loadMissing('permissions')
            ->flatMap(fn (Role $role) => $role->permissions->pluck('slug'))
            ->contains($permission);
    }

    /** IDs das empresas em que o usuário tem vínculo aprovado. */
    public function approvedCompanyIds(?array $positions = null): array
    {
        return $this->memberships()
            ->where('status', MemberStatus::Approved->value)
            ->when($positions, fn ($q) => $q->whereIn('position', $positions))
            ->pluck('company_id')
            ->all();
    }

    public function belongsToCompany(Company|int $company, ?array $positions = null): bool
    {
        $id = $company instanceof Company ? $company->id : $company;

        return in_array($id, $this->approvedCompanyIds($positions), true);
    }
}
