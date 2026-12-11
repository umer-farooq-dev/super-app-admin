<?php

namespace Modules\Rental\Http\Requests\Concerns;

use Illuminate\Validation\Validator;
use Modules\Rental\Support\RentalTripTypes;

/**
 * A provider flow that is switched on needs at least one trip type the platform allows, or it
 * looks on but can never be booked. Shared by the admin provider settings, the vendor panel and
 * the vendor app.
 */
trait ValidatesProviderFlows
{
    /** Approx. pickup time bounds: whole numbers 1–99 of the chosen unit; max must be greater than min (QA DB-VP-016). */
    public const PICKUP_TIME_MAX = 99;

    /**
     * Rules for the approx. pickup time pair, shared by the admin provider settings, the vendor
     * panel and the vendor app so all three accept the same values.
     */
    public static function pickupTimeRules(string $min, string $max, string $unit): array
    {
        return [
            $min => 'required|integer|min:1|max:'.self::PICKUP_TIME_MAX,
            $max => 'required|integer|min:1|max:'.self::PICKUP_TIME_MAX.'|gt:'.$min,
            $unit => 'required|in:min,hours,days',
        ];
    }

    public static function pickupTimeMessages(string $min, string $max): array
    {
        $whole = translate('messages.Pickup time must be a whole number from 1 to :max', ['max' => self::PICKUP_TIME_MAX]);

        return [
            $min.'.integer' => $whole, $min.'.min' => $whole, $min.'.max' => $whole,
            $max.'.integer' => $whole, $max.'.min' => $whole, $max.'.max' => $whole,
            $max.'.gt' => translate('messages.Maximum pickup time must be greater than the minimum'),
        ];
    }

    /**
     * @param  array<string, array{status: bool, types: array}>  $flows  keyed by flow
     * @param  array<string, string>  $fields  error key per flow
     * @param  bool  $rejectDisallowed  the app posts raw values: say so when a type the platform has
     *                                  off is sent. The panels never post those (their inputs are
     *                                  disabled), and the save keeps the earlier hidden choices.
     */
    protected function validateProviderFlows(Validator $validator, array $flows, array $fields, bool $rejectDisallowed = false): void
    {
        $platform = RentalTripTypes::platform();

        foreach (RentalTripTypes::FLOWS as $flow) {
            $submitted = array_values(array_filter((array) ($flows[$flow]['types'] ?? []), 'is_string'));
            $allowed = $platform[$flow]['status'] ? $platform[$flow]['types'] : [];

            if ($rejectDisallowed && ($blocked = array_diff($submitted, $allowed))) {
                $validator->errors()->add($fields[$flow], translate('messages.These trip types are turned off by the admin: :types', [
                    'types' => implode(', ', array_map([RentalTripTypes::class, 'label'], $blocked)),
                ]));

                continue;
            }

            // A flow the platform has off isn't saved from the form, so its status doesn't matter here.
            if ($platform[$flow]['status'] && ! empty($flows[$flow]['status']) && ! array_intersect($submitted, $allowed)) {
                $validator->errors()->add($fields[$flow], translate('messages.Choose at least one trip type for :flow', [
                    'flow' => RentalTripTypes::flowLabel($flow),
                ]));
            }
        }
    }
}
