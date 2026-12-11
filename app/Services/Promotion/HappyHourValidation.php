<?php

namespace App\Services\Promotion;

use App\Models\HappyHour;
use App\Rules\ImageFile;
use App\Services\System\DateTimeFormatService;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The checks on the admin's happy hour screens, moved out of `HappyHourController` (doc section 130).
 *
 * Each method returns the validator UNEVALUATED, and the controller keeps asking it where it always did. That is the point of a
 * service here and not a FormRequest: every one of these runs behind something that must come first (the 404 of a module-scoped
 * lookup, the "already ended" and "ongoing" refusals, the "only a pending request can be decided" check, a branch on the status in
 * the URL), and a FormRequest validates before the controller body starts, which would change what an invalid request answers.
 * The bodies, comments and messages are the controller's, moved verbatim.
 */
class HappyHourValidation
{
    /**
     * One validator for both save paths, because they are the same form.
     *
     * The schedule builder posts flat hidden fields rather than three sets of columns, so which
     * of them is required depends on the duration type -- and the two per-entry checks that
     * cannot be expressed as field rules (custom's parallel day/time lists, and the range's own
     * ordering) run in the after() hook.
     */
    public function form(Request $request, ?HappyHour $existing = null): ValidatorContract
    {
        $validator = Validator::make($request->all(), [
            'title' => 'array',
            'title.0' => 'required|string|max:100',
            'title.*' => 'nullable|string|max:100',
            // Matches the form's own maxlength, so a value that got past the browser -- a
            // translation tab filled by script, a replayed request -- is refused here.
            'short_description' => 'nullable|array',
            'short_description.*' => 'nullable|string|max:150',
            'lang' => 'required|array',
            'cover_image' => ImageFile::rules($existing ? 'nullable' : 'required'),
            'icon' => ImageFile::rules($existing ? 'nullable' : 'required'),
            // gt:0, not min:0. A nought per cent happy hour takes nothing off, but every store
            // that enrols still has its own standing discount REPLACED by it -- so saving one
            // quietly puts those stores back to full price for the window.
            'discount' => 'required|numeric|gt:0|max:100',
            // Required only when the toggle is on: min_order_enabled carries that state, since the
            // checkbox itself posts nothing when off. Without this the form saved a happy hour
            // whose minimum was switched on and empty.
            'min_order_amount' => 'required_if:min_order_enabled,1|nullable|numeric|min:0',
            'duration_type' => 'required|in:daily,weekly,custom',
            // The expanded rows are per date, so a window has to end on the day it starts. 23:00
            // itself is out: the window is an hour long, so it would wrap to 00:00:00, which then
            // sorts before start_time and makes every "is it running" comparison false. The latest
            // usable start is therefore 22:59.
            'start_time' => 'required_unless:duration_type,custom|nullable|date_format:H:i|before:23:00',
            // Custom carries its dates in custom_days, and a permanent weekly rule has no range at
            // all -- it matches on weekday alone -- so neither can require one.
            'date_range' => [
                Rule::requiredIf(fn () => $request->input('duration_type') !== HappyHour::DURATION_CUSTOM
                    && ! $request->boolean('is_permanent')),
                'nullable',
                'string',
            ],
            // Comma-joined by the "Select Days" modal.
            'weekly_days' => 'required_if:duration_type,weekly|nullable|string',
            'custom_days' => 'required_if:duration_type,custom|nullable|string',
            'custom_times' => 'required_if:duration_type,custom|nullable|string',
        ], [
            'title.0.required' => translate('messages.Default title is required'),
            'start_time.before' => translate('messages.Latest start time') . ': ' . app(DateTimeFormatService::class)->time('23:00'),
        ]);

        $validator->after(function ($v) use ($request, $existing) {
            $this->validateDateRangeOrder($v, $request, $existing);

            if ($request->input('duration_type') === HappyHour::DURATION_CUSTOM) {
                $this->validateCustomSchedule($v, $request, $existing);
            }
        });

        return $validator;
    }

    /** The stores picked to enrol into a happy hour. */
    public function enrollment(Request $request): ValidatorContract
    {
        return Validator::make($request->all(), [
            'store_ids' => 'required|array|min:1',
            'store_ids.*' => 'required|integer',
        ], [
            'store_ids.required' => translate('messages.Please select a store'),
            'store_ids.array' => translate('messages.Please select a store'),
        ]);
    }

    /** The reason an admin owes a store when refusing its enrolment request. */
    public function rejectionReason(Request $request): ValidatorContract
    {
        return Validator::make($request->all(), [
            'rejection_reason' => 'required|string|max:255',
        ], [
            'rejection_reason.required' => translate('messages.Rejection reason is required'),
        ]);
    }

    private function validateDateRangeOrder($validator, Request $request, ?HappyHour $existing = null): void
    {
        if ($request->input('duration_type') === HappyHour::DURATION_CUSTOM
            || $request->boolean('is_permanent')
            || ! $request->input('date_range')) {
            return;
        }

        [$start, $end] = array_pad(explode(' - ', (string) $request->input('date_range')), 2, null);

        // A reversed range expands to nothing, which would save a happy hour that owns no dates
        // and can therefore never run.
        if ($start && $end && strtotime($end) < strtotime($start)) {
            $validator->errors()->add('date_range', translate('messages.the end date must be on or after the start date'));
        }

        $earliest = $this->earliestAllowedDate($existing);

        // Expanding into dates that have already passed writes rows that can never fire.
        if ($start && date('Y-m-d', strtotime($start)) < $earliest) {
            $validator->errors()->add('date_range', translate('messages.the schedule cannot start in the past'));
        }

        if ($end && date('Y-m-d', strtotime($end)) < $earliest) {
            $validator->errors()->add('date_range', translate('messages.the schedule cannot end in the past'));
        }
    }

    private function validateCustomSchedule($validator, Request $request, ?HappyHour $existing = null): void
    {
        $days = array_values(array_filter(explode(',', (string) $request->input('custom_days'))));
        $times = array_values(array_filter(explode(',', (string) $request->input('custom_times'))));

        // Mismatched lengths would silently drop the unpaired dates during expansion.
        if (count($days) !== count($times)) {
            $validator->errors()->add('custom_times', translate('messages.every selected day needs its own time'));

            return;
        }

        if (count($days) !== count(array_unique($days))) {
            $validator->errors()->add('custom_days', translate('messages.the same day cannot be selected twice'));
        }

        $today = now()->toDateString();
        // Dates the record already held stay valid on edit; only newly added ones have to be
        // today or later.
        $alreadyStored = array_map(fn ($d) => date('Y-m-d', strtotime($d)), $existing?->custom_days ?? []);

        foreach ($days as $day) {
            if (strtotime($day) === false) {
                $validator->errors()->add('custom_days', translate('messages.the selected days contain an invalid date'));

                break;
            }

            if (date('Y-m-d', strtotime($day)) < $today && ! in_array(date('Y-m-d', strtotime($day)), $alreadyStored, true)) {
                $validator->errors()->add('custom_days', translate('messages.the selected days cannot be in the past'));

                break;
            }
        }

        foreach ($times as $time) {
            if (! preg_match('/^\d{1,2}:\d{2}$/', $time) || strtotime($time) === false) {
                $validator->errors()->add('custom_times', translate('messages.the selected days contain an invalid time'));

                break;
            }

            if (strtotime($time) >= strtotime('23:00')) {
                $validator->errors()->add('custom_times', translate('messages.Latest start time') . ': ' . app(DateTimeFormatService::class)->time('23:00'));

                break;
            }
        }
    }

    /**
     * Earliest date a submission may name.
     *
     * Normally today, but an edit keeps whatever start the record already had -- otherwise a run
     * that began last week could not be touched without first being dragged forward.
     */
    private function earliestAllowedDate(?HappyHour $existing): string
    {
        $today = now()->toDateString();
        $stored = $existing?->start_date?->format('Y-m-d');

        return $stored && $stored < $today ? $stored : $today;
    }
}
