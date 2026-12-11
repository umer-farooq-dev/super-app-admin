<?php

namespace App\Http\Requests\Panel\Admin\Order;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The new delivery time the ADMIN picks for one upcoming order of a repeat series.
 *
 * The format is what a datetime-local input posts. Whether the time is in the future and inside the
 * gap between the neighbouring orders is decided by `RepeatOrderService::reschedule()`, which reads
 * the series under a lock. Same rules as the vendor panel's `Vendor\Order\RepeatRescheduleRequest`,
 * a separate class on purpose (D15: the two panels are kept apart). Plain FormRequest, so a failure
 * redirects back with the error bag (§5 D2).
 */
class RepeatRescheduleRequest extends FormRequest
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
            'schedule_at' => 'required|date_format:Y-m-d\TH:i',
        ];
    }
}
