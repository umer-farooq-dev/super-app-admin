<?php

namespace App\Http\Middleware;

use App\Support\Vendor\StoreContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ProviderRentalModuleCheckMiddleware
{
    /**
     * Handle an incoming request.
     *
     * Driver management moved to the Business sidebar (settled 2026-10-18): a vendor opens it
     * with no store selected, so `Helpers::get_store_data()` is null there by design -- and this
     * check used to read that null as "not a Rental store" and refuse every request, 404ing the
     * very links the Business sidebar had just offered. At the Business level the question is
     * "does this vendor run a Rental provider at all", not "is the one store I'm not on, one".
     *
     * @param Closure(Request): (Response) $next
     */
    public function handle(Request $request, Closure $next)
    {
        if (\App\CentralLogics\Helpers::get_store_data()?->module_type == 'rental') {
            return $next($request);
        }

        if (StoreContext::isBusiness() && $this->vendorRunsRental()) {
            return $next($request);
        }

        return abort(404);
    }

    private function vendorRunsRental(): bool
    {
        $vendorId = StoreContext::vendor()?->id;

        return $vendorId && \App\Models\Store::withoutGlobalScopes()
            ->where('vendor_id', $vendorId)
            ->whereHas('module', fn ($module) => $module->where('module_type', 'rental'))
            ->exists();
    }
}
