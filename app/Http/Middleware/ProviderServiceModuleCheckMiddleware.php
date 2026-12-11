<?php

namespace App\Http\Middleware;

use App\Support\Vendor\StoreContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ProviderServiceModuleCheckMiddleware
{
    /**
     * Handle an incoming request.
     *
     * Serviceman management lives on the Business sidebar (decision #33 / F5): a vendor opens it
     * with no store selected, so `Helpers::get_store_data()` is null there by design -- and this
     * check used to read that null as "not a Service store" and refuse every request, 404ing the
     * very links the Business sidebar had just offered. At the Business level the question is
     * "does this vendor run a Service provider at all", not "is the one store I'm not on, one".
     *
     * @param Closure(Request): (Response) $next
     */
    public function handle(Request $request, Closure $next)
    {
        if (addon_published_status('Service') && \App\CentralLogics\Helpers::get_store_data()?->module_type == 'service') {
            return $next($request);
        }

        if (addon_published_status('Service') && StoreContext::isBusiness() && $this->vendorRunsService()) {
            return $next($request);
        }

        return abort(404);
    }

    private function vendorRunsService(): bool
    {
        $vendorId = StoreContext::vendor()?->id;

        return $vendorId && \App\Models\Store::withoutGlobalScopes()
            ->where('vendor_id', $vendorId)
            ->whereHas('module', fn ($module) => $module->where('module_type', 'service'))
            ->exists();
    }
}
