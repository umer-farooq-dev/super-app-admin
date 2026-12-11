<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\CentralLogics\Helpers;
use App\Navigation\VendorNav;
use App\Support\Vendor\StoreContext;

class VendorMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        StoreContext::forget();
        // Its per-request store facts are memoised statically; the store can change between requests.
        VendorNav::flush();

        if (Auth::guard('vendor')->check()) {
            if (!auth('vendor')->user()->status) {
                auth()->guard('vendor')->logout();
                return redirect()->route('home');
            }

            if (session('login_remember_token') !== auth('vendor')->user()?->login_remember_token) {
                auth()->guard('vendor')->logout();
                session()->invalidate();
                session()->regenerateToken();
                $user_link = Helpers::get_login_url('store_login_url');
                return redirect()->route('login', [$user_link])
                    ->withErrors(['Your session has expired. Please log in again.']);
            }

            return $this->storeGate($request, $next);
        } else if (Auth::guard('vendor_employee')->check()) {
            if (Auth::guard('vendor_employee')->user()->is_logged_in == 0) {
                auth()->guard('vendor_employee')->logout();
                return redirect()->route('home');
            }
            // The employee works for the vendor, across their stores: the vendor being switched off
            // ends their access, not one store being closed (multi-store plan, decision #25).
            if (!auth('vendor_employee')->user()->vendor?->status) {
                auth()->guard('vendor_employee')->logout();
                return redirect()->route('home');
            }

            if (session('login_remember_token') !== Auth::guard('vendor_employee')->user()?->login_remember_token) {
                auth()->guard('vendor_employee')->logout();
                session()->invalidate();
                session()->regenerateToken();
                $user_link = Helpers::get_login_url('store_employee_login_url');
                return redirect()->route('login', [$user_link])
                    ->withErrors(['Your session has expired. Please log in again.']);
            }
            return $this->storeGate($request, $next);
        }

        // Not signed in: the vendor login, not the home page. `home` follows the landing-page
        // setting, which can be an outside site (QA DB-VP-020); a vendor URL should lead to the
        // vendor's sign-in, as the expired-session branches above already do.
        return redirect()->route('login', [Helpers::get_login_url('store_login_url')]);
    }

    /**
     * The panel has two levels (multi-store plan, decision #28). Pages about the vendor as a whole
     * run at either; every other page is about one store, and needs one selected — else the
     * Business dashboard — and approved — else the "under review" gate. Done here rather than per
     * route group so the Rental and Service module routes behind this middleware are covered too.
     */
    private function storeGate(Request $request, Closure $next)
    {
        // Opening a Business page makes the Business level the panel's view, so the switcher and
        // the next store page agree with what is on screen. The wallet is one of them: it is the
        // vendor's, so it never opens inside a store (a bookmark, the back button, a search hit).
        if ($request->routeIs('vendor.business.*', 'vendor.wallet.*', 'vendor.wallet-method.*') && ! StoreContext::selectBusiness()) {
            return redirect()->route('vendor.dashboard');
        }

        if ($request->routeIs(...self::VENDOR_LEVEL_ROUTES)) {
            return $next($request);
        }

        $store = StoreContext::store();

        if ($store === null) {
            // Not the business dashboard by name: with `module:business_overview` on it an employee
            // who lacks that key would be refused and sent straight back here, and the two would
            // bounce off each other. VendorNav resolves the first Business page they can open.
            if ($request->expectsJson()) {
                return response()->json(['message' => translate('messages.Select a store first')], 409);
            }

            $landing = VendorNav::businessLandingUrl();

            // Null means there is no page at this level this role may open and no store to fall
            // back to -- a vendor with no stores whose employee holds `business_management` alone.
            // Refusing here ENDS it; redirecting anywhere would be refused again and bounce.
            abort_if($landing === null, 403, translate('messages.Access denied'));

            return redirect($landing);
        }

        // A store the admin has not approved keeps its dashboard -- rendered behind the review
        // notice -- and its item management; the rest of the panel waits for the decision.
        // `vendor.vehicle.*` is allowed above, but the vehicle's review actions wait with the rest of reviews.
        if (! $store->isApproved() && (! $request->routeIs(...self::STORE_REVIEW_ROUTES) || $request->routeIs(...self::STORE_REVIEW_WITHHELD))) {
            return $request->expectsJson() || ! $request->isMethod('GET')
                ? response()->json(['message' => $store->isProvider()
                    ? translate('messages.This provider is under review')
                    : translate('messages.This store is under review')], 403)
                : redirect()->route('vendor.dashboard');
        }

        return $next($request);
    }

    /**
     * What a store under review still opens: its dashboard, and item management -- for a rental
     * provider that is vehicle management (vehicles, their categories and brands).
     *
     * The two module dashboards are the same page under another name. `vendor.dashboard` does not
     * render anything for a rental or a service store -- DashboardController forwards them to
     * their own dashboard -- so leaving those out let the gate allow a route that immediately
     * went somewhere the gate refused, and the two bounced off each other until the browser gave
     * up. A pending service provider could not be opened at all.
     */
    private const STORE_REVIEW_ROUTES = [
        'vendor.dashboard', 'vendor.dashboard.*',
        'vendor.providerDashboard', 'vendor.service.dashboard',
        'vendor.item.*', 'vendor.pharmacy-item.*', 'vendor.addon.*', 'vendor.category.*', 'vendor.store-category.*',
        'vendor.vehicle.*', 'vendor.vehicle_category.*', 'vendor.vehicle_brand.*',
        // A service provider's item management is service management. Its routes share the
        // `vendor.service.` prefix with bookings and reports, so they are named one by one; the
        // details page's review actions are left out with the rest of reviews.
        'vendor.service.list', 'vendor.service.export', 'vendor.service.add', 'vendor.service.store',
        'vendor.service.edit', 'vendor.service.update', 'vendor.service.status', 'vendor.service.recommended',
        'vendor.service.delete', 'vendor.service.get-categories', 'vendor.service.pending-list',
        'vendor.service.requested-view', 'vendor.service.pending-delete', 'vendor.service.gallery',
        'vendor.service.gallery-view', 'vendor.service.bulk-*', 'vendor.service.details.index',
        'vendor.service.details.faq.*', 'vendor.service.ai.*',
    ];

    /** Carved out of STORE_REVIEW_ROUTES above: a store under review still waits for the decision on vehicle reviews. */
    private const STORE_REVIEW_WITHHELD = ['vendor.vehicle.review.*'];

    /** Pages about the vendor as a whole, or the panel itself, reachable with no store selected. */
    private const VENDOR_LEVEL_ROUTES = [
        'vendor.business.*', 'vendor.switch', 'vendor.lang', 'vendor.site_direction',
        'vendor.search.routing', 'vendor.recent.search', 'vendor.store.clicked.route', 'vendor.store.token',
        'vendor.get-store-data', 'vendor.profile.*', 'vendor.wallet.*', 'vendor.wallet-method.*',
        'vendor.employee.*', 'vendor.custom-role.*', 'vendor.report.*',
        // The notification feed is readable at both levels: the Business overview collects every
        // reachable store's rows, and `notification.open` switches scope on the way through, so
        // it must not be bounced back for having no store selected yet.
        'vendor.notification.*',
        // Couriers, drivers and servicemen are the vendor's now, assigned to one or more of
        // their stores/providers (decisions #25, #33), and their management moved to the
        // Business sidebar alongside employees (settled 2026-10-18, rule #1). Without these this
        // gate treated "no store selected" as "nothing to show" and sent every one of their
        // Business-level links straight back to vendor.business.dashboard.
        'vendor.delivery-man.*', 'vendor.driver.*', 'vendor.service.serviceman.*',
        // The Business earning report's Service tab. Only the earning report: the module's
        // booking and tax reports still read the open store.
        'vendor.service.report.earning-*', 'vendor.service.report.expense-breakdown',
    ];
}
