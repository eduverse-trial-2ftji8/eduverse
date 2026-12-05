<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\TenantMembership;

class PlanLimitService
{
    /**
     * Map a metered resource to the plan limit key and a counter.
     */
    public function currentUsage(Tenant $tenant, string $resource): int
    {
        return TenantContextUsage::for($tenant, $resource);
    }

    public function canAdd(Tenant $tenant, string $resource): bool
    {
        $limit = $tenant->limit($resource, 0);

        // 0 means unlimited for the resources we meter today.
        if ($limit <= 0) {
            return true;
        }

        return $this->currentUsage($tenant, $resource) < $limit;
    }
}
