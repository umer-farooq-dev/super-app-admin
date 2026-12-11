<?php

namespace App\Services\Promotion;

use App\Models\BogoOffer;
use App\Rules\ImageFile;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * The checks on the admin's BOGO screens, moved out of `BogoOfferController` (doc sections 131 and 132).
 *
 * Each method returns the validator UNEVALUATED, and the controller keeps asking it where it always did. That is the point of a
 * service here and not a FormRequest: most of these run behind something that must come first (the 404 of a module-scoped lookup,
 * the "already ended" refusal, the "only a pending or rejected enrolment can be edited" check, a branch on the status in the URL),
 * and a FormRequest validates before the controller body starts, which would change what an invalid request answers.
 * The rules, comments and messages are the controller's, moved verbatim. The two checks that DO come first in their method (the create
 * form and the store picker) are plain FormRequests under `Panel/Admin/Promotion/`, and the create one reads `rules()` from here.
 */
class BogoOfferValidation
{
    /**
     * The edit form of an offer. The create form is `Panel/Admin/Promotion/BogoOfferRequest`, which reads the same `rules()` and
     * `messages()` from here.
     */
    public function form(Request $request, BogoOffer $offer): ValidatorContract
    {
        return Validator::make(
            $request->all(),
            $this->rules(updating: true, quantityLocked: $offer->isQuantityLocked(), offer: $offer),
            $this->messages()
        );
    }

    /** The admin putting a store on the offer: the store and both item lists. */
    public function newEnrollment(Request $request): ValidatorContract
    {
        return Validator::make($request->all(), [
            'store_id' => 'required|integer',
            'buy_items' => 'required|array|min:1',
            'get_items' => 'required|array|min:1',
        ]);
    }

    /** The admin reworking an existing enrolment's picks. */
    public function enrollmentItems(Request $request): ValidatorContract
    {
        return Validator::make($request->all(), [
            'buy_items' => 'required|array|min:1',
            'get_items' => 'required|array|min:1',
        ]);
    }

    /**
     * A refusal owes the store a reason, so one is required and must survive trimming --
     * a field of spaces is an empty field.
     *
     * 255, matching the column and Happy Hour's identical rule. It was 1000, which the
     * textarea also allowed, and `rejection_reason` is varchar(255): with sql_mode not
     * strict on this server, a longer reason was accepted, silently truncated on write,
     * and shown back to the store cut off mid-sentence.
     */
    public function rejectionReason(Request $request): ValidatorContract
    {
        return Validator::make($request->all(), [
            'rejection_reason' => 'required|string|max:255',
        ], [
            'rejection_reason.required' => translate('messages.Rejection reason is required'),
        ]);
    }

    public function rules(bool $updating = false, bool $quantityLocked = false, ?BogoOffer $offer = null): array
    {
        $earliest = $this->earliestAllowedDate($offer);

        $rules = [
            // title[] and lang[] are parallel arrays, so the default entry is validated by index
            // -- the same shape every other multilingual form on the panel posts.
            // Not `required`: the .0 rule below already fires when the whole array is missing,
            // and both being required produced two messages for one empty field.
            'title' => 'array',
            'title.0' => 'required|string|max:30',
            'title.*' => 'nullable|string|max:30',
            'description' => 'nullable|array',
            'description.*' => 'nullable|string|max:150',
            'lang' => 'required|array',
            'image' => ImageFile::rules($updating ? 'nullable' : 'required'),
            // A window that has already passed can never serve a bundle. An edit keeps whatever
            // start the offer already had as its floor, or a run that began last week could not
            // be touched without first being dragged forward -- the same allowance Happy Hour
            // makes in earliestAllowedDate().
            'start_date' => 'required|date|after_or_equal:'.$earliest,
            // after, not after_or_equal. These carry a time, so an equal start and end is a window
            // of zero length -- an offer that is never running, which stores can still be invited
            // to and enrol in. Happy Hour's range is dates alone, where start == end is one
            // legitimate day, so the two rules differ on purpose.
            'end_date' => 'required|date|after:start_date|after_or_equal:'.$earliest,
            'usage_limit_total' => 'nullable|integer|min:1',
            'usage_limit_per_customer' => 'nullable|integer|min:1',
            // Two order types, not three. 6amMart has no dine-in concept -- PlaceOrderRequest
            // validates in:take_away,delivery,parcel -- and parcel carries nothing to bundle.
            'order_types' => (BogoOffer::orderTypesEnabled() ? 'required' : 'nullable').'|array',
            'order_types.*' => 'in:delivery,take_away',
        ];

        if (! $quantityLocked) {
            $rules['buy_qty'] = 'required|integer|min:1';
            $rules['get_qty'] = 'required|integer|min:1';
        }

        return $rules;
    }

    /**
     * Earliest date a submission may name: today, or an existing offer's own start if it began
     * before today.
     */
    private function earliestAllowedDate(?BogoOffer $offer): string
    {
        $today = now()->format('Y-m-d');
        $stored = $offer?->start_date?->format('Y-m-d');

        return $stored && $stored < $today ? $stored : $today;
    }

    public function messages(): array
    {
        return [
            'start_date.after_or_equal' => translate('messages.The offer cannot start in the past'),
            'end_date.after_or_equal' => translate('messages.The offer cannot end before it starts or in the past'),
            'title.0.required' => translate('messages.Default title is required'),
            'order_types.required' => translate('messages.At least one order type must be selected'),
            'order_types.*.in' => translate('messages.Unsupported order type'),
        ];
    }
}
