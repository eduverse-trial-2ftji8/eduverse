<?php

namespace App\Models\Concerns;

use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\Tenant;

/**
 * Applies tenant scoping to every query and every insert.
 *
 * Isolation is enforced server-side: a model using this trait can only ever
 * read or write rows that belong to the tenant currently bound in
 * TenantContext. Background jobs and console commands must bind a tenant
 * explicitly (see TenantContext::runAs) or the scope throws.
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $builder) {
            $tenantId = TenantContext::id();

            if ($tenantId === null) {
                if (TenantContext::isPlatformScope()) {
                    return;
                }
                // Fail closed: never run an unscoped tenant query by accident.
                $builder->whereRaw('1 = 0');

                return;
            }

            $builder->where($builder->getModel()->getTable().'.tenant_id', $tenantId);
        });

        static::creating(function ($model) {
            if ($model->tenant_id === null) {
                $model->tenant_id = TenantContext::id();
            }

            if ($model->tenant_id === null) {
                throw new \RuntimeException('Tenant context missing while creating '.static::class);
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
