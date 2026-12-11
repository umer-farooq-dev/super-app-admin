<?php

namespace App\Http\Middleware;

use App\CentralLogics\Helpers;
use App\Navigation\VendorNav;
use App\Support\ApiEnvelope;
use App\Support\Vendor\StoreContext;
use Closure;
use Illuminate\Http\Request;

/**
 * The vendor panel's employee module permissions on the vendor API (runs after vendor.api).
 *
 * Lived in Modules/Rental until the core Business endpoints needed it too (QA Vendor-47): it names
 * no Rental class, and a core route may not depend on a module that `modules_statuses.json` can
 * switch off.
 *
 * The owner is always let through. An employee needs one of the listed permission keys in their
 * role — the same keys the rental role form saves and `module:` checks on the panel routes; a key
 * VendorNav draws from another (store_setup from business_section, reviews and chat from
 * customer_engagement) accepts those too. Reviews also need the review section switched on, as
 * on the panel. `owner` alone means the owner only (the employee's token acts on the owner's
 * account otherwise).
 *
 *   ->middleware(VendorApiPermission::class.':vehicle')
 *   ->middleware(VendorApiPermission::class.':store_setup,vehicle')   // any of them
 */
class VendorApiPermission
{
    public const OWNER = 'owner';

    public function handle(Request $request, Closure $next, string ...$permissions): mixed
    {
        $employee = $request->input('vendor_employee');

        if (! $employee) {
            return $next($request);
        }

        if ($permissions === [self::OWNER]) {
            return $this->denied('owner_only', translate('messages.Only the store owner can do this'));
        }

        $granted = (array) json_decode((string) $employee->role?->modules, true);

        foreach ($permissions as $permission) {
            if (array_intersect(self::grantKeys($permission), $granted) && $this->visible($permission)) {
                return $next($request);
            }
        }

        return $this->denied('permission', translate('messages.Access denied'));
    }

    /** The role keys that grant a permission: VendorNav's `grant` list, else the key itself. */
    public static function grantKeys(string $permission): array
    {
        return (array) (VendorNav::units()[$permission]['grant'] ?? $permission);
    }

    /** The store / platform conditions the panel adds on top of the role (reviews only). */
    private function visible(string $permission): bool
    {
        if ($permission === 'reviews') {
            return (bool) (Helpers::get_business_settings('review_section') ?? 1)
                && (bool) StoreContext::store()?->reviews_section;
        }

        return true;
    }

    private function denied(string $code, string $message): mixed
    {
        return response()->json(
            ApiEnvelope::make(config('response.forbidden_403'), null, [['code' => $code, 'message' => $message]]),
            403
        );
    }
}
