<?php

namespace App\Http\Controllers\Api\PublicSite;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Lead;
use App\Models\Tenant;
use App\Models\TenantBranding;
use App\Support\TenantContext;
use Illuminate\Http\Request;

class PublicSiteController extends Controller
{
    /**
     * Resolve a tenant from a slug, subdomain or custom domain.
     */
    protected function resolveTenant(string $identifier): ?Tenant
    {
        $host = request()->getHost();

        $byDomain = Tenant::where('custom_domain', $host)
            ->orWhereHas('domains', fn ($q) => $q->where('host', $host))
            ->first();

        if ($byDomain) {
            return $byDomain;
        }

        return Tenant::where('slug', $identifier)->where('status', 'active')->first();
    }

    public function site(string $identifier)
    {
        $tenant = $this->resolveTenant($identifier);

        if (! $tenant || $tenant->status !== 'active') {
            return response()->json(['message' => 'Site not found.'], 404);
        }

        return TenantContext::runAs($tenant->id, function () use ($tenant) {
            $branding = TenantBranding::first();

            $courses = Course::where('status', 'published')
                ->where('is_public', true)
                ->orderByDesc('published_at')
                ->get()
                ->map(fn (Course $c) => [
                    'id' => $c->id,
                    'title' => $c->title,
                    'slug' => $c->slug,
                    'description' => $c->description,
                    'price' => (float) $c->price,
                    'currency' => $c->currency,
                ]);

            return response()->json([
                'tenant' => [
                    'name' => $tenant->name,
                    'slug' => $tenant->slug,
                    'display_name' => $tenant->display_name,
                    'bio' => $branding?->bio,
                    'logo' => $branding?->logo_path,
                    'colors' => [
                        'primary' => $branding?->primary_color ?? '#2563eb',
                        'secondary' => $branding?->secondary_color ?? '#0f172a',
                    ],
                    'socials' => $branding?->socials ?? [],
                    'seo' => $branding?->seo ?? [],
                ],
                'courses' => $courses,
            ]);
        });
    }

    public function lead(Request $request, string $identifier)
    {
        $tenant = $this->resolveTenant($identifier);

        if (! $tenant || $tenant->status !== 'active') {
            return response()->json(['message' => 'Site not found.'], 404);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:30'],
            'message' => ['nullable', 'string', 'max:2000'],
            'source' => ['nullable', 'string', 'max:30'],
        ]);

        $lead = TenantContext::runAs($tenant->id, fn () => Lead::create([
            'tenant_id' => $tenant->id,
            'name' => $data['name'],
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'source' => $data['source'] ?? 'website',
            'notes' => $data['message'] ?? null,
            'stage' => 'new',
        ]));

        return response()->json(['status' => 'received', 'lead_id' => $lead->id], 201);
    }
}
