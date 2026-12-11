<?php

namespace App\Http\Controllers\Vendor\Notification;

use App\Http\Controllers\BaseController;
use App\Models\UserNotification;
use App\Services\System\NotificationService;
use App\Services\System\UserNotificationService;
use App\Support\Notification\VendorNotificationTarget;
use App\Support\Vendor\StoreContext;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * The vendor panel's notification feed.
 *
 * Scope follows StoreContext, the same as every other vendor screen:
 *   - Business overview: every store the actor can reach, plus the vendor-wide rows
 *     that belong to no single store.
 *   - A store: that store's rows only.
 *
 * Both shapes are produced by NotificationService::getVendorFeed(), which the vendor
 * app API already used; this adds the panel on top of the same query rather than a
 * second one that could drift from it.
 */
class NotificationController extends BaseController
{
    public function __construct(
        private readonly NotificationService $notificationService,
        private readonly UserNotificationService $userNotificationService,
    ) {}

    public function index(?Request $request): View
    {
        $store = StoreContext::store();

        $feed = $this->notificationService->getVendorFeed([
            'vendor_id' => StoreContext::vendor()?->id,
            'zone_id' => $store?->zone_id,
            'store_id' => $store?->id,
            'store_ids' => $store === null ? StoreContext::accessibleStoreIds() : [],
        ], ['per_page' => 20, 'page' => $request->query('page', 1)]);

        // The view prints these and nothing else: no decoding, no branching on type,
        // no route building in Blade.
        $rows = $feed->getCollection()->map(fn (UserNotification $row) => $this->present($row));

        return view('vendor-views.notification.list', [
            'notifications' => $feed,
            'rows' => $rows,
            'isBusiness' => $store === null,
            'scopeLabel' => $store?->name ?? translate('messages.Business overview'),
        ]);
    }

    /**
     * Act on one notification: move to the store it is about, then open its page.
     *
     * The scope switch is the point. A vendor reading the Business overview sees rows
     * from every store, and the rest of the panel answers for one store at a time, so
     * following a store's notification without switching would land them on another
     * store's data.
     */
    public function open(mixed $id): RedirectResponse
    {
        $notification = $this->userNotificationService->findForVendor($id, StoreContext::vendor()?->id);

        if (! $notification) {
            abort(404);
        }

        $storeId = VendorNotificationTarget::storeId($notification);

        // A store row the actor can no longer reach -- unassigned since, or the store
        // removed -- keeps the row readable but has nowhere to send them.
        if ($storeId !== null && ! StoreContext::canAccess($storeId)) {
            abort(403);
        }

        if ($storeId !== null) {
            StoreContext::select($storeId);
        }

        [$route, $parameters] = $storeId === null
            // A vendor-wide notice is about the business, so it stays at that level.
            ? ['vendor.business.dashboard', []]
            : VendorNotificationTarget::for($notification);

        return redirect()->route($route, $parameters);
    }

    /**
     * One row, flattened to what the template prints.
     */
    private function present(UserNotification $row): array
    {
        $data = VendorNotificationTarget::data($row);
        $storeId = VendorNotificationTarget::storeId($row);

        return [
            'id' => $row->id,
            'title' => $data['title'] ?? '',
            'description' => $data['description'] ?? '',
            // UserNotification::getCreatedAtAttribute() hands back a formatted string, not a
            // Carbon instance, so this parses rather than calling diffForHumans() on it.
            'created_at' => Carbon::parse($row->created_at)->diffForHumans(),
            'store_name' => $data['store_name'] ?? null,
            'is_store_specific' => $storeId !== null,
            'action_url' => route('vendor.notification.open', ['id' => $row->id]),
            'action_label' => $storeId !== null
                ? translate('messages.Go to store')
                : translate('messages.View'),
        ];
    }
}
