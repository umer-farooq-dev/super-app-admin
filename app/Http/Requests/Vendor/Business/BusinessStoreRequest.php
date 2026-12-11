<?php

namespace App\Http\Requests\Vendor\Business;

use App\Http\Requests\Admin\Vendor\AdminStoreAddRequest;
use App\Rules\EmailAddress;
use App\Rules\ImageFile;
use App\Rules\PhoneNumber;
use App\Rules\TaxIdentificationNumber;
use Illuminate\Validation\Rule;
use App\CentralLogics\Helpers;
use App\Models\Module;
use App\Models\Store;
use App\Services\System\ValidationErrorService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * A store the vendor adds or edits from the Business level (multi-store plan, Phase 5). Same fields
 * as the admin's Add Store, plus the TIN block from the design; the admin form's placement checks
 * (zone serves the module, pin inside the zone, delivery time floor) are shared.
 */
class BusinessStoreRequest
{
    /**
     * The business types a vendor may open a store in: the four core ones, plus each addon type
     * whose addon is published.
     *
     * Service asks the same question as Rental -- is the addon published -- rather than
     * service_api_module_active(), which answers "is the module being browsed a service module".
     * The Business level browses no module at all, so that check was always false and a service
     * store could never be added even where the addon was published and the zone served it.
     */
    public static function moduleTypes(): array
    {
        return array_values(array_filter([
            'grocery', 'food', 'pharmacy', 'ecommerce',
            addon_published_status('Rental') ? 'rental' : null,
            service_addon_active() ? 'service' : null,
        ]));
    }

    public static function rules(?int $storeId = null): array
    {
        return [
            'name.0' => 'required',
            'name.*' => 'max:191',
            'address.0' => 'required',
            'address.*' => 'max:1000',
            'latitude' => 'required|numeric',
            'longitude' => 'required|numeric',
            'email' => EmailAddress::rules('required'),
            'phone' => PhoneNumber::rules('required', $storeId ? Rule::unique('stores', 'phone')->ignore($storeId) : 'stores'),
            'minimum_delivery_time' => 'required|numeric',
            'maximum_delivery_time' => 'required|numeric|gte:minimum_delivery_time',
            'delivery_time_type' => 'required|in:min,hours,days',
            'zone_id' => 'required|exists:zones,id',
            'module_id' => $storeId ? 'nullable' : ['required', Rule::exists('modules', 'id')->whereIn('module_type', self::moduleTypes())->where('status', 1)],
            'logo' => ImageFile::rules($storeId ? 'nullable' : 'required'),
            // Required when the store is added (the design); an older store edited without them
            // stays valid.
            'cover_photo' => ImageFile::rules($storeId ? 'nullable' : 'required'),
            'tin' => TaxIdentificationNumber::rules($storeId ? 'nullable' : 'required'),
            'tin_expire_date' => ($storeId ? 'nullable' : 'required').'|date|after_or_equal:today',
            'tin_certificate_image' => 'nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:2048',
            // Rental only (see errorsFor); the zones a customer may pick a vehicle up from.
            'pickup_zones' => 'nullable|array',
            'pickup_zones.*' => 'integer|exists:zones,id',
        ];
    }

    /**
     * Every error this form can produce, in the legacy list shape the panel JS reads.
     *
     * Moved here from Vendor/Business/StoreController, which had to import both the Validator
     * facade and CentralLogics for it (doc section 43). The rules and messages it validates against
     * are this class's own, and the placement check it merges is the admin request's -- already
     * imported above -- so nothing else had to move with it.
     */
    public static function errorsFor(Request $request, ?Store $store): array
    {
        $validator = Validator::make($request->all(), self::rules($store?->id), self::messages());

        if ($validator->fails()) {
            return Helpers::error_processor($validator);
        }

        $moduleId = $store?->module_id ?? (int) $request->module_id;

        if ($pickup = self::pickupZoneErrors($request->all(), $moduleId)) {
            return $pickup;
        }

        $placement = AdminStoreAddRequest::placementErrors($request, $moduleId);

        return collect($placement)->map(fn ($message, $code) => ['code' => $code, 'message' => $message])->values()->all();
    }

    /**
     * The `{code, message}` list for a store form, or [] when the fields are valid. Moved from the vendor
     * app's StoreController::validationErrors, which now only adds the placement checks after it.
     *
     * @return array<int, array{code: string, message: string}>
     */
    public static function errors(array $input, ?int $storeId = null): array
    {
        $validator = Validator::make($input, self::rules($storeId), self::messages());

        return $validator->fails() ? app(ValidationErrorService::class)->format($validator) : [];
    }

    /**
     * A rental store names at least one pickup zone -- where a customer may collect the vehicle --
     * as the admin's Add provider asks. Shared by the panel form and the vendor app (add and
     * update); no other business type has pickup zones.
     */
    public static function pickupZoneErrors(array $input, mixed $moduleId): array
    {
        if (! empty($input['pickup_zones']) || Module::whereKey($moduleId)->value('module_type') !== 'rental') {
            return [];
        }

        return [['code' => 'pickup_zones', 'message' => translate('You must select a pickup zone')]];
    }

    public static function messages(): array
    {
        return AdminStoreAddRequest::messages() + [
            'module_id.required' => translate('messages.Select a business type'),
            'maximum_delivery_time.gte' => translate('messages.Maximum delivery time must be greater than minimum'),
        ];
    }
}
