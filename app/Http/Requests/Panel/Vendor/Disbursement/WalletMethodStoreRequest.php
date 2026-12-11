<?php

namespace App\Http\Requests\Panel\Vendor\Disbursement;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Adding a disbursement method to the vendor's wallet.
 *
 * The per-method detail fields are defined in `withdrawal_methods.method_fields`, so their names
 * are not known here. The whole input is handed on as `fields` and the service keeps only the
 * ones the chosen method declares — which is exactly what the old controller did inline.
 *
 * Panel request — plain FormRequest, so a failed validation redirects back with the error bag
 * rather than emitting the API envelope. See
 * Documentation/architecture/panel-refactor-implementation.md §5 D2.
 */
class WalletMethodStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * `withdraw_method` was previously unvalidated, and a missing or unknown id reached
     * `WithdrawalMethod::find()` and then `$method->method_fields` — a null dereference. It is
     * now required and has to exist.
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'withdraw_method' => 'required|exists:withdrawal_methods,id',
        ];
    }

    public function payload(mixed $vendorId): array
    {
        return [
            'vendor_id' => $vendorId,
            'withdraw_method_id' => $this->input('withdraw_method'),
            'fields' => $this->all(),
        ];
    }
}
