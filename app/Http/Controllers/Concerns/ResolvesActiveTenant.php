<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

trait ResolvesActiveTenant
{
    protected function activeTenant(Request $request): Tenant
    {
        $tenantId = $request->session()->get('valtora_active_tenant_id');
        if ($tenantId) {
            $found = Tenant::find($tenantId);
            if ($found) {
                return $found;
            }
        }

        $tenant = Tenant::orderByRaw("CASE WHEN status = 'live' THEN 0 ELSE 1 END")->orderBy('id')->firstOrFail();
        $request->session()->put('valtora_active_tenant_id', $tenant->id);

        return $tenant;
    }

    protected function allTenants(): Collection
    {
        return Tenant::orderByRaw("CASE WHEN status = 'live' THEN 0 ELSE 1 END")->orderBy('name')->get();
    }

    protected function sharedShellData(Request $request): array
    {
        $tenant = $this->activeTenant($request);
        $tenants = $this->allTenants();

        return [
            'activeTenant' => $tenant,
            'allTenants' => $tenants,
            'navPendingApprovals' => $tenant->approvalItems()->where('status', 'pending')->count(),
            'navEscalatedCount' => $tenant->conversations()->where('status', 'escalated')->count(),
            'navLeadCount' => $tenant->leads()->count(),
            'navPromoOpen' => now()->timezone('Africa/Lagos')->hour >= 8 && now()->timezone('Africa/Lagos')->hour < 20,
        ];
    }
}
