<?php

namespace App\Http\Middleware;

use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        foreach ($permissions as $permission) {
            if (! $user->hasPermission($permission, TenantContext::id())) {
                return response()->json([
                    'message' => 'Missing permission: '.$permission,
                    'code' => 'permission_denied',
                ], 403);
            }
        }

        return $next($request);
    }
}
