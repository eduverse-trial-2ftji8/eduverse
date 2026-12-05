<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Binds the active tenant for the request.
 *
 * The tenant is chosen from (in order): the X-Tenant header (id or slug),
 * the {tenant} route parameter, or the single active membership of the user.
 * The browser can never select a tenant the authenticated user is not an
 * active member of.
 */
class ResolveTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $identifier = $request->header('X-Tenant')
            ?? $request->route('tenant')
            ?? $request->input('tenant_id');

        if ($identifier === null) {
            $memberships = $user->memberships()->where('status', 'active')->get();

            if ($memberships->count() === 1) {
                $identifier = $memberships->first()->tenant_id;
            } elseif ($memberships->count() > 1) {
                return response()->json([
                    'message' => 'Tenant context required.',
                    'code' => 'tenant_required',
                    'tenants' => $memberships->map(fn ($m) => [
                        'id' => $m->tenant_id,
                        'role' => $m->role,
                        'name' => Tenant::find($m->tenant_id)?->name,
                    ])->values(),
                ], 400);
            }
        }

        if ($identifier === null) {
            return response()->json(['message' => 'No tenant membership.', 'code' => 'no_tenant'], 403);
        }

        $tenant = is_numeric($identifier)
            ? Tenant::find((int) $identifier)
            : Tenant::where('slug', $identifier)->first();

        if (! $tenant) {
            return response()->json(['message' => 'Tenant not found.', 'code' => 'tenant_not_found'], 404);
        }

        if ($tenant->status !== 'active') {
            return response()->json(['message' => 'Tenant suspended.', 'code' => 'tenant_suspended'], 403);
        }

        $membership = TenantMembership::where('tenant_id', $tenant->id)
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->first();

        if (! $membership && ! $user->isSuperAdmin()) {
            return response()->json(['message' => 'Forbidden for this tenant.', 'code' => 'tenant_forbidden'], 403);
        }

        TenantContext::set($tenant);

        if ($membership) {
            $request->attributes->set('tenant_role', $membership->role);
        }

        return $next($request);
    }
}
