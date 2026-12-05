<?php

namespace App\Http\Middleware;

use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePlatformStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isPlatformStaff()) {
            return response()->json(['message' => 'Platform staff only.', 'code' => 'platform_forbidden'], 403);
        }

        TenantContext::usePlatformScope();

        return $next($request);
    }
}
