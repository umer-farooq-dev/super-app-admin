<?php

namespace App\Http\Requests\Panel\Vendor\Wallet;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Panel request — plain FormRequest (§5 D2).
 *
 * `amount` and `withdraw_method` were never validated; the controller instead relied on two inline
 * comparisons, one of which (`(string) $amount > .01`) is the only thing that stopped a 0.001
 * withdrawal. That guard is now `gt:0.01`, which rejects the same values — 0.01 included, since it
 * is not *greater* than 0.01.
 */
class WithdrawRequestRequest extends FormRequest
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
        return [
            'withdraw_method' => 'required|exists:withdrawal_methods,id',
            'amount' => 'required|numeric|gt:0.01',
        ];
    }
}
