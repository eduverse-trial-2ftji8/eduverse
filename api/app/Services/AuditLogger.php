<?php

namespace App\Services;

use App\Models\PlatformAuditLog;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class AuditLogger
{
    public function log(string $action, ?Model $target = null, array $before = [], array $after = [], ?Request $request = null): PlatformAuditLog
    {
        return PlatformAuditLog::create([
            'actor_id' => $request?->user()?->id ?? auth()->id(),
            'action' => $action,
            'target_type' => $target ? $target::class : null,
            'target_id' => $target?->getKey(),
            'tenant_id' => $target?->tenant_id ?? TenantContext::id(),
            'before_data' => $before ?: null,
            'after_data' => $after ?: null,
            'ip' => $request?->ip(),
            'correlation_id' => $request?->attributes->get('correlation_id'),
        ]);
    }
}
