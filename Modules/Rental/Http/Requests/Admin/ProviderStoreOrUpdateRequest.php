<?php

namespace Modules\Rental\Http\Requests\Admin;

use App\Models\Vendor;
use App\Rules\EmailAddress;
use App\Rules\ImageFile;
use App\Rules\PhoneNumber;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use MatanYadaev\EloquentSpatial\Objects\Point;
use Modules\Rental\Http\Requests\Concerns\ValidatesProviderFlows;

/**
 * The admin provider form, create and edit.
 *
 * `authorize()` carries the "is provider registration switched on" gate, because the screen has
 * always answered that **before** looking at the input -- a FormRequest validates after
 * authorisation, so the order is preserved only if the check sits here. `failedAuthorization()`
 * reproduces the screen's own answer (a toast and a redirect) rather than a 403.
 *
 * The out-of-zone coordinate check runs in `withValidator()` after the rules, exactly where the
 * controller ran it, and adds its message to `latitude` as before.
 */
class ProviderStoreOrUpdateRequest extends FormRequest
{
    use ValidatesProviderFlows;

    private ?string $refusal = null;

    private mixed $provider = null;

    /**
     * The two refusals this screen answers before it looks at the input, in the order it answers
     * them: the provider being edited must exist, and provider registration must be switched on.
     *
     * Both are `authorize()` rather than rules because a FormRequest validates after
     * authorisation, and the edit screen has always reported a missing provider ahead of anything
     * about the form.
     */
    public function authorize(): bool
    {
        if ($this->providerId() !== null && ! $this->provider()) {
            $this->refusal = translate('messages.information_not_found');

            return false;
        }

        $status = app(\App\Services\System\BusinessSettingService::class)->findValue('toggle_store_registration');

        if (! (isset($status) && $status !== '0')) {
            $this->refusal = translate('No data found');

            return false;
        }

        return true;
    }

    protected function failedAuthorization(): void
    {
        Toastr::error($this->refusal);

        throw new HttpResponseException(back());
    }

    /** The provider being edited, looked up once. Null while creating. */
    public function provider(): mixed
    {
        if ($this->providerId() === null) {
            return null;
        }

        return $this->provider ??= \App\Models\Store::find($this->providerId());
    }

    /** The provider being edited, or null while creating. */
    public function providerId(): mixed
    {
        return $this->route('id');
    }

    public function rules(): array
    {
        $id = $this->providerId();

        // A provider belongs to an existing vendor (multi-store plan, decision #9). Email and
        // phone are the provider's own business contact; the vendor's sign-in is edited on the
        // vendor's page. $id is the provider (store) id when editing.
        return [
            'vendor_id' => $id ? 'nullable' : ['required', Rule::exists('vendors', 'id')->where('approval_status', Vendor::APPROVAL_APPROVED)],
            'name' => 'required',
            'address' => 'required',
            'latitude' => 'required',
            'longitude' => 'required',
            'email' => EmailAddress::rules('required'),
            'phone' => PhoneNumber::rules('required', 'stores,phone'.($id ? ','.$id : '')),
            'zone_id' => 'required',
            'logo' => ImageFile::rules($id ? 'nullable' : 'required'),
            'business_plan' => $id ? 'nullable' : 'required',
            'package_id' => $id ? 'nullable' : 'required_if:business_plan,subscription-based',
        ] + self::pickupTimeRules('minimum_delivery_time', 'maximum_delivery_time', 'delivery_time_type');
    }

    public function messages(): array
    {
        return self::pickupTimeMessages('minimum_delivery_time', 'maximum_delivery_time');
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->zone_id && ! $this->insideChosenZone()) {
                $validator->errors()->add('latitude', translate('messages.Coordinates out of zone'));

                return;
            }

            // Create only, and deliberately spelled 'subscription-base' while the rule above says
            // 'subscription-based'. Both spellings are the screen's own; neither is corrected here.
            if ($this->providerId() === null && $this->business_plan == 'subscription-base' && ! $this->package_id) {
                $validator->errors()->add('package_id', translate('messages.You must select a package'));
            }
        });
    }

    private function insideChosenZone(): bool
    {
        return (bool) \App\Models\Zone::query()
            ->whereContains('coordinates', new Point($this->latitude, $this->longitude, POINT_SRID))
            ->where('id', $this->zone_id)
            ->first();
    }
}
