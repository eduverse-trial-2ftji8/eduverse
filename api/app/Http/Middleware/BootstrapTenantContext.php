<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Binds a provisional tenant context before route model binding runs.
 *
 * Laravel resolves route parameters before the route's own middleware, so a
 * tenant-scoped model would otherwise 404 on every request. This middleware
 * runs first in the API stack, resolves the caller from the bearer token and
 * binds the requested tenant so model binding can scope correctly. The tenant
 * is re-validated against the caller's membership by ResolveTenant, which
 * rejects cross-tenant requests before any controller runs.
 */
class BootstrapTenantContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('sanctum');

        if (! $user && $request->bearerToken()) {
            $user = PersonalAccessToken::findToken($request->bearerToken())?->tokenable;
        }

        if ($user) {
            {
                $identifier = $request->header('X-Tenant')
                    ?? $request->route('tenant')
                    ?? $request->input('tenant_id');

                if ($identifier === null) {
                    $ids = TenantMembership::where('user_id', $user->id)
                        ->where('status', 'active')
                        ->pluck('tenant_id');

                    if ($ids->count() === 1) {
                        $identifier = $ids->first();
                    }
                }

                if ($identifier !== null) {
                    $tenant = is_numeric($identifier)
                        ? Tenant::find((int) $identifier)
                        : Tenant::where('slug', $identifier)->first();

                    if ($tenant) {
                        TenantContext::set($tenant);
                    }
                }
            }
        }

        return $next($request);
    }
}
