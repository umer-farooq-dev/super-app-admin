<?php

namespace App\Http\Requests\Panel\Vendor\Wallet;

use App\CentralLogics\Helpers;
use App\Models\StoreWallet;
use App\Services\System\BusinessSettingService;
use App\Support\Vendor\StoreContext;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Paying collected cash back to the admin through a gateway.
 *
 * The old inline validator answered `response()->json(['errors' => …], 403)` — the legacy list
 * dialect at **HTTP 403**, not 422 and not the field-keyed map. `failedValidation()` reproduces it
 * exactly, including the status code, because the screen's JS reads `data.errors[i].message`.
 * See §5 D2.
 */
class CollectCashPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        $minimum = max(
            (float) Helpers::getDecimalPlaces(),
            (float) (app(BusinessSettingService::class)->value('min_amount_to_pay_store', false) ?? 0),
        );
        $cashInHand = max(0, (float) StoreWallet::where('vendor_id', StoreContext::vendorId())->value('collected_cash'));

        return [
            'payment_gateway' => 'required',
            'amount' => ['required', 'numeric', 'min:'.$minimum, 'max:'.$cashInHand],
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            response()->json(['errors' => Helpers::error_processor($validator)], 403)
        );
    }
}
