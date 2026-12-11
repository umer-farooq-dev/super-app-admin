<?php

namespace App\Http\Requests\Admin\Vendor;

use App\Models\Vendor;
use App\Models\Zone;
use App\Rules\EmailAddress;
use App\Rules\ImageFile;
use App\Rules\PhoneNumber;
use App\Rules\TaxIdentificationNumber;
use App\Services\Zone\ModuleZoneService;
use Carbon\CarbonInterval;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use MatanYadaev\EloquentSpatial\Objects\Point;

/**
 * The rules for a store the admin creates for an existing vendor — shared by Store Management
 * (store goes into the panel's module) and the vendor's page (module chosen on the form, as
 * store_module_id). Both forms submit over ajax and expect {errors: [...]}, so callers run
 * these through Validator rather than resolving a FormRequest.
 */
class AdminStoreAddRequest
{
    /**
     * Module types a store can be added to from the vendor's page: every store-based type, as on
     * the vendor's own Add store. A rental store also needs its pickup zones (see addStore).
     */
    public const VENDOR_PAGE_MODULE_TYPES = ['grocery', 'food', 'pharmacy', 'ecommerce', 'rental', 'service'];

    public static function rules(bool $moduleChosenOnForm): array
    {
        return [
            'vendor_id' => ['required', Rule::exists('vendors', 'id')->where('approval_status', Vendor::APPROVAL_APPROVED)],
            'name.0' => 'required',
            'name.*' => 'max:191',
            'address.0' => 'required',
            'address.*' => 'max:1000',
            'latitude' => 'required|numeric',
            'longitude' => 'required|numeric',
            'email' => EmailAddress::rules('required'),
            'phone' => PhoneNumber::rules('required', 'stores'),
            // Same rules the store's settings screen uses, so a range cannot be created here and
            // then be unsaveable there. `numeric` is what makes min/max/gt compare the number.
            'minimum_delivery_time' => 'required|numeric|min:1|max:999',
            'maximum_delivery_time' => 'required|numeric|min:1|max:999|gt:minimum_delivery_time',
            'delivery_time_type' => 'required',
            'zone_id' => 'required',
            'logo' => ImageFile::rules('required'),
            // The form already marks Business cover with an asterisk (index.blade.php:273) and the
            // vendor's own add form requires it; only this request lagged. Both EDIT arms stay
            // nullable: the file input is empty on an edit submit and the controller keeps the
            // existing image, so requiring it there would force a pointless re-upload.
            //
            // The named message is there because ImageFile is implicit and answers a blank value
            // with its own string, which a `required` entry in messages() cannot replace -- and
            // this form has three image inputs, where "Image is required" names none of them.
            'cover_photo' => ImageFile::rules('required', null, translate('messages.Cover photo is required')),
            // The TIN block is required on the Add Store design. The shape rule lives in
            // TaxIdentificationNumber so this form, the vendor's own and the admin's edit screen
            // cannot drift apart (the owner asked for every path to be the same).
            'tin' => TaxIdentificationNumber::rules('required'),
            // A certificate that has already expired is no certificate. `after_or_equal` rather
            // than `after`, to match the vendor's own store form (BusinessStoreRequest), which has
            // always allowed a certificate that runs out today.
            'tin_expire_date' => 'required|date|after_or_equal:today',
            'pickup_zones' => 'nullable|array',
            'pickup_zones.*' => 'integer|exists:zones,id',
            'store_module_id' => $moduleChosenOnForm
                ? ['required', Rule::exists('modules', 'id')->whereIn('module_type', self::VENDOR_PAGE_MODULE_TYPES)]
                : 'nullable',
        ];
    }

    /**
     * The checks a rule array cannot express: the pin must sit inside the chosen zone, and a
     * delivery time in minutes cannot start below ten. [field => message] for whichever fail.
     */
    public static function placementErrors(Request $request, ?int $moduleId = null): array
    {
        // Same rule as vendor registration: a store in a module its zone does not serve could
        // never be reached by a customer.
        if ($moduleId && $request->zone_id
            && ! in_array($moduleId, app(ModuleZoneService::class)->connectedModuleIds($request->zone_id), true)) {
            return ['zone_id' => translate('messages.This zone is not connected to the selected module')];
        }

        if ($request->zone_id && ! Zone::query()
            ->whereContains('coordinates', new Point($request->latitude, $request->longitude, POINT_SRID))
            ->where('id', $request->zone_id)
            ->exists()) {
            return ['latitude' => translate('messages.Please select a location within the selected zone.')];
        }

        if ($request->delivery_time_type == 'min' && (int) $request->input('minimum_delivery_time') < 10) {
            return ['minimum_delivery_time' => translate('messages.Minimum delivery time').': '.CarbonInterval::minutes(10)->forHumans()];
        }

        return [];
    }

    public static function messages(): array
    {
        return [
            'vendor_id.required' => translate('messages.Select a vendor'),
            'vendor_id.exists' => translate('messages.Select an approved vendor'),
            'store_module_id.required' => translate('messages.Select a business type'),
            'name.0.required' => translate('Default name is required'),
            'address.0.required' => translate('Default address is required'),
        ];
    }
}
