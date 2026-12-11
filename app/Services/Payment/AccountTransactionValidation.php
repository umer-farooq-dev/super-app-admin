<?php

namespace App\Services\Payment;

use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The checks on the admin's "collect cash" form, kept out of `AccountTransactionController` (doc section 129).
 *
 * It returns the validator UNEVALUATED, and that is deliberate. The controller reads it lazily and in a particular order: it adds a
 * cross-check error to the validator's message bag (which runs the rules first, so the rule failures come out in front of it),
 * does its balance lookups, and only then asks `fails()`. It also adds "No data found" and "Insufficient balance" to the same bag.
 * A FormRequest would have validated before any of that and changed what an invalid request answers (for instance a malformed vendor id
 * that makes a lookup throw would stop being a 500), so the rules moved here verbatim instead.
 */
class AccountTransactionValidation
{
    public function collectCash(Request $request): ValidatorContract
    {
        return Validator::make($request->all(), [
            'type' => 'required|in:store,deliveryman,rider',
            'method' => 'required',
            // Either one names the vendor: `vendor_id` from the collect-cash screen, or
            // `store_id` from a store or provider page, where the cash on screen is held by the
            // vendor who owns it. Both are accepted so a page that still sends a store keeps
            // working; the money is the vendor's either way.
            'vendor_id' => Rule::requiredIf(fn () => $request['type'] === 'store' && ! $request['store_id']),
            'store_id' => Rule::requiredIf(fn () => $request['type'] === 'store' && ! $request['vendor_id']),
            'deliveryman_id' => 'required_if:type,deliveryman',
            'rider_id' => 'required_if:type,rider',
            'amount' => 'required|numeric|min:0.01',
        ]);
    }
}
