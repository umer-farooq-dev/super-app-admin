<?php

namespace App\Traits\Item;

use App\Models\Item;
use App\Models\Module;
use App\Support\Vendor\StoreContext;
use Illuminate\Support\Facades\Config;

trait PharmacyBranchTrait
{
    protected function isPharmacyAdmin(mixed $itemId = null): bool
    {
        $sharedMedicine = is_numeric($itemId) ? Item::storelessQuery()->whereKey($itemId)->first(['items.id', 'items.module_id']) : null;

        if ($sharedMedicine && Config::get('module.current_module_id') != $sharedMedicine->module_id) {
            Config::set('module.current_module_id', $sharedMedicine->module_id);
            Config::set('module.current_module_type', 'pharmacy');

            return true;
        }

        if (Config::get('module.current_module_id')) {
            return Config::get('module.current_module_type') === 'pharmacy';
        }

        $moduleId = request()->query('module_id', session('current_module'));
        $module = is_numeric($moduleId) ? Module::find($moduleId) : null;

        if ($module?->module_type !== 'pharmacy') {
            return false;
        }

        Config::set('module.current_module_id', $module->id);
        Config::set('module.current_module_type', $module->module_type);

        return true;
    }

    protected function isPharmacyStore(): bool
    {
        return (StoreContext::store() ?? request()->input('vendor')?->stores[0] ?? null)?->module_type === 'pharmacy';
    }

    protected function isPharmacyCustomer(): bool
    {
        return (config('module.current_module_data')['module_type'] ?? null) === 'pharmacy';
    }

    protected function pharmacy(string $controller, string $method): mixed
    {
        return app()->call([app($controller), $method], request()->route()->parameters());
    }
}
