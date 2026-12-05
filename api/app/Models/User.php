<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $guarded = [];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_platform_staff' => 'boolean',
            'preferences' => 'array',
        ];
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class)->withPivot('tenant_id')->withTimestamps();
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(TenantMembership::class);
    }

    public function teacherProfile(): HasOne
    {
        return $this->hasOne(TeacherProfile::class);
    }

    public function parentProfile(): HasOne
    {
        return $this->hasOne(ParentProfile::class);
    }

    public function studentProfiles(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    public function guardianLinks(): HasMany
    {
        return $this->hasMany(GuardianRelationship::class, 'parent_user_id');
    }

    public function isPlatformStaff(): bool
    {
        return (bool) $this->is_platform_staff;
    }

    public function isSuperAdmin(): bool
    {
        return $this->roles()->where('name', 'super_admin')->where('scope', 'platform')->exists();
    }

    /**
     * Role names held by the user, optionally scoped to one tenant.
     */
    public function roleNames(?int $tenantId = null): array
    {
        return $this->roles()
            ->where(function ($q) use ($tenantId) {
                $q->whereNull('role_user.tenant_id');
                if ($tenantId !== null) {
                    $q->orWhere('role_user.tenant_id', $tenantId);
                }
            })
            ->pluck('name')
            ->unique()
            ->values()
            ->all();
    }

    public function membershipFor(?int $tenantId): ?TenantMembership
    {
        if ($tenantId === null) {
            return null;
        }

        return $this->memberships()->where('tenant_id', $tenantId)->first();
    }

    public function hasRole(string $role, ?int $tenantId = null): bool
    {
        return in_array($role, $this->roleNames($tenantId), true);
    }

    public function hasPermission(string $permission, ?int $tenantId = null): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        $roleIds = $this->roles()
            ->where(function ($q) use ($tenantId) {
                $q->whereNull('role_user.tenant_id');
                if ($tenantId !== null) {
                    $q->orWhere('role_user.tenant_id', $tenantId);
                }
            })
            ->pluck('roles.id');

        if ($roleIds->isEmpty()) {
            return false;
        }

        return Permission::whereIn('id', function ($q) use ($roleIds) {
            $q->select('permission_id')->from('permission_role')->whereIn('role_id', $roleIds);
        })->where('name', $permission)->exists();
    }

    public function activeTenants()
    {
        return Tenant::whereIn('id', $this->memberships()->where('status', 'active')->select('tenant_id'));
    }
}
