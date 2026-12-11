<?php

namespace App\Services\Admin;

use App\CentralLogics\Helpers;
use App\Models\Admin;
use App\Services\BaseService;
use Illuminate\Support\Facades\DB;

class AdminService extends BaseService
{
    private const SUPER_ADMIN_ROLE_ID = 1;

    public function findSuperAdmin(): ?Admin
    {
        return Admin::where('role_id', self::SUPER_ADMIN_ROLE_ID)->first();
    }

    public function findSuperAdminEmail(): mixed
    {
        return $this->findSuperAdmin()?->getRawOriginal('email');
    }

    public function find(mixed $id): ?Admin
    {
        return Admin::find($id);
    }

    /** Whether a row with this id is still in `admins`: a plain table read, not the model, so no scope or cache can answer for it. */
    public function existsById(int $id): bool
    {
        return DB::table('admins')->where('id', $id)->exists();
    }

    /**
     * Whether the signed-in admin's role carries a module permission.
     *
     * The mirror of `VendorEmployeeService::canManageModule()`, and a wrapper for the same reason:
     * the check belongs to the actor, so a panel controller asks a service rather than reaching
     * into `Helpers` itself (doc section 62).
     */
    public function canManageModule(string $module): bool
    {
        return $this->modulePermission($module) === true;
    }

    /**
     * Whether the signed-in admin may act on a module, by role.
     *
     * The body is `Helpers::module_permission_check()` moved here verbatim (doc section 118), which
     * now delegates to it. 495 call sites remain on the helper, nearly all of them sidebar blades,
     * so the body moved rather than the calls.
     *
     * `$mod_name` is untyped, as the helper's parameter was. 479 of those calls pass a string
     * literal and the rest pass a variable holding one, so a `string` hint would be right in
     * practice -- but `canManageModule()` above already provides the typed entry point, and
     * narrowing this one would change what the helper accepts.
     *
     * The zone clause is not a permission at all: a zone-scoped admin is refused the `zone` module
     * outright, whatever their role carries. The role_id 1 fallback runs last, so a super admin
     * who is zone-scoped is still refused that one module.
     */
    public function modulePermission($mod_name): bool
    {
        if (! auth('admin')->user()->role) {
            return false;
        }

        if ($mod_name == 'zone' && auth('admin')->user()->zone_id) {
            return false;
        }

        $permission = auth('admin')->user()->role->modules;
        if (isset($permission) && in_array($mod_name, (array) json_decode($permission)) == true) {
            return true;
        }

        if (auth('admin')->user()->role_id == 1) {
            return true;
        }

        return false;
    }

    /**
     * Where this admin should land when they cannot see the dashboard.
     *
     * Same reason as `canManageModule()` above: the question is about the actor, so a panel
     * controller asks the service instead of importing `Helpers` for one call.
     */
    public function landingUrl(): ?string
    {
        return Helpers::admin_landing_url();
    }

    /** An admin with the image relation resolved, or null. */
    public function findWithStorage($id)
    {
        return Admin::withStorage()->find($id);
    }

    /** Login and password-reset screens: is this email the super admin's? */
    public function superAdminEmailExists(mixed $email): bool
    {
        return Admin::where('email', $email)->where('role_id', self::SUPER_ADMIN_ROLE_ID)->exists();
    }

    public function findSuperAdminByEmail(mixed $email): ?Admin
    {
        return Admin::where('email', $email)->where('role_id', self::SUPER_ADMIN_ROLE_ID)->first();
    }

    public function findSuperAdminByPhone(mixed $phone): ?Admin
    {
        return Admin::where('phone', $phone)->where('role_id', self::SUPER_ADMIN_ROLE_ID)->first();
    }
}
