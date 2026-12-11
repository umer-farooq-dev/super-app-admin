<?php

namespace App\Support\Addon;

use Nwidart\Modules\Activators\FileActivator;
use Nwidart\Modules\Module;

/**
 * nwidart's file activator, plus a refusal to load an add-on that does not fit this core.
 *
 * Every module boot asks the activator whether the module is enabled -- the provider manifest
 * filters on it before a single module class is touched -- so answering "no" here keeps a
 * mismatched add-on's providers, routes, views and bindings out of the process entirely. That is
 * the only gate that needs no cooperation from the add-on's own code, which is exactly the code
 * that may be too old (or too new) to run.
 *
 * modules_statuses.json is left as the client set it. Once a compatible version is uploaded the
 * same stored status loads it again, with nothing to switch back on.
 */
class CompatibleModuleActivator extends FileActivator
{
    public function hasStatus(Module|string $module, bool $status): bool
    {
        $name = $module instanceof Module ? $module->getName() : $module;

        $enabled = parent::hasStatus($module, true) && AddonCompatibility::isCompatible($name);

        return $enabled === $status;
    }
}
