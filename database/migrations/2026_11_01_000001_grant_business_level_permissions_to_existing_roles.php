<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Backward compatibility for QA Vendor-47.
 *
 * `vendor.business.*` used to carry no `module:` guard: holding `business_management` reached the
 * Business level and, with it, the overview, the store list and the business settings in one go.
 * Those three pages are now grantable one by one (`business_overview`, `store_management`,
 * `business_settings`), so a role saved before this change would lose them the moment the guards
 * land.
 *
 * `business_management` cannot be a grant fallback for the new keys the way `employee` is for
 * `role`: every actor who reaches the Business level holds it, which would make the finer keys
 * undeniable and the whole permission cosmetic. So the roles already in the database are brought
 * forward once, here, and from then on a role carries exactly what was ticked.
 */
return new class extends Migration
{
    private const NEW_KEYS = ['business_overview', 'store_management', 'business_settings'];

    public function up(): void
    {
        DB::table('employee_roles')
            ->select('id', 'modules')
            ->where('modules', 'like', '%business_management%')
            ->orderBy('id')
            ->chunk(200, function ($roles) {
                foreach ($roles as $role) {
                    $modules = json_decode((string) $role->modules, true);

                    // Not an array, or the LIKE matched something that is not the key: leave it be.
                    if (! is_array($modules) || ! in_array('business_management', $modules, true)) {
                        continue;
                    }

                    $merged = array_values(array_unique(array_merge($modules, self::NEW_KEYS)));

                    if (count($merged) === count($modules)) {
                        continue;
                    }

                    DB::table('employee_roles')->where('id', $role->id)->update(['modules' => json_encode($merged)]);
                }
            });
    }

    public function down(): void
    {
        // Irreversible by design: after this ran, a role may have been edited and the new keys
        // ticked or unticked deliberately. Removing them would throw that away.
    }
};
