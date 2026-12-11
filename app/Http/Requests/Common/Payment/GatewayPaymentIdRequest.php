<?php

namespace App\Http\Requests\Common\Payment;

use App\Traits\System\ProcessorTrait;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * The one check every payment gateway entry route makes: a `payment_id` that is a UUID. A failure answers the gateways' own
 * 400 envelope (`GATEWAYS_DEFAULT_400`), not the panel or API error shape, so the gateway pages and their callers keep reading
 * what they always read. Plain FormRequest on purpose: BaseRequest has its own, incompatible `responseFormatter`.
 */
class GatewayPaymentIdRequest extends FormRequest
{
    use ProcessorTrait;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'payment_id' => 'required|uuid',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            response()->json($this->responseFormatter(GATEWAYS_DEFAULT_400, null, $this->errorProcessor($validator)), 400)
        );
    }
}
