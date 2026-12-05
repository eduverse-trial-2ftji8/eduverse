<?php

namespace App\Http\Middleware;

use App\Services\PlanLimitService;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforcePlanLimit
{
    public function __construct(protected PlanLimitService $limits) {}

    public function handle(Request $request, Closure $next, string $resource): Response
    {
        $tenant = TenantContext::tenant();

        if ($tenant && ! $this->limits->canAdd($tenant, $resource)) {
            return response()->json([
                'message' => 'Plan limit reached for '.$resource.'.',
                'code' => 'plan_limit',
                'resource' => $resource,
                'limit' => $tenant->limit($resource, 0),
                'current' => $this->limits->currentUsage($tenant, $resource),
            ], 402);
        }

        return $next($request);
    }
}
