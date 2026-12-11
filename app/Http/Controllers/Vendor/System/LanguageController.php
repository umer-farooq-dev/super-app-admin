<?php

namespace App\Http\Controllers\Vendor\System;

use App\Http\Controllers\Controller;
use App\Services\System\BusinessSettingService;
use Illuminate\Http\RedirectResponse;

/**
 * Switches the vendor panel's locale.
 *
 * The session writes and the language-file reload stay here — a service may not touch the
 * session (architecture rule 1). Only the settings lookup moved out.
 *
 * Extends `Controller`, not `BaseController`, deliberately: the two are identical apart from
 * `BaseController` implementing `ControllerInterface`, which forces an `index()`. This controller
 * has one action and no listing, so that would be a method invented purely to satisfy an
 * interface. See the refactor doc §5 D1.
 */
class LanguageController extends Controller
{
    public function __construct(
        protected BusinessSettingService $businessSettingService,
    ) {
    }

    public function lang(string $locale): RedirectResponse
    {
        session()->forget('vendor_language_settings');
        $this->businessSettingService->findSystemLanguage('vendor_language_settings');
        session()->put('vendor_site_direction', $this->businessSettingService->languageDirection($locale));
        session()->put('vendor_local', $locale);

        return back();
    }
}
