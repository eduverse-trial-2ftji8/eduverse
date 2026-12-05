<?php

namespace App\Support;

use App\Models\Tenant;
use Closure;

/**
 * Holds the active tenant for the current request / job.
 *
 * Two modes:
 *  - tenant mode: a concrete tenant id, every tenant-owned query is scoped.
 *  - platform mode: cross-tenant access for platform admins and console
 *    tooling. Only Super Admin endpoints and explicit console commands may
 *    enable it.
 */
class TenantContext
{
    protected static ?int $tenantId = null;

    protected static ?Tenant $tenant = null;

    protected static bool $platformScope = false;

    public static function id(): ?int
    {
        return self::$tenantId;
    }

    public static function tenant(): ?Tenant
    {
        return self::$tenant;
    }

    public static function isPlatformScope(): bool
    {
        return self::$platformScope;
    }

    public static function set(?Tenant $tenant): void
    {
        self::$tenant = $tenant;
        self::$tenantId = $tenant?->id;
        self::$platformScope = false;
    }

    public static function setId(?int $tenantId): void
    {
        self::$tenant = $tenantId ? Tenant::withoutGlobalScopes()->find($tenantId) : null;
        self::$tenantId = $tenantId;
        self::$platformScope = false;
    }

    public static function usePlatformScope(bool $enabled = true): void
    {
        self::$platformScope = $enabled;
        if ($enabled) {
            self::$tenantId = null;
            self::$tenant = null;
        }
    }

    public static function forget(): void
    {
        self::$tenant = null;
        self::$tenantId = null;
        self::$platformScope = false;
    }

    /**
     * Run a callback inside a tenant context and always restore the previous one.
     */
    public static function runAs(?int $tenantId, Closure $callback): mixed
    {
        $previousId = self::$tenantId;
        $previousTenant = self::$tenant;
        $previousPlatform = self::$platformScope;

        try {
            if ($tenantId === null) {
                self::usePlatformScope();
            } else {
                self::setId($tenantId);
            }

            return $callback();
        } finally {
            self::$tenantId = $previousId;
            self::$tenant = $previousTenant;
            self::$platformScope = $previousPlatform;
        }
    }
}
