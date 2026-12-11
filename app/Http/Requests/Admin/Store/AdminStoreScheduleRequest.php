<?php

namespace App\Http\Requests\Admin\Store;

/** Admin → a store's opening hours: one slot added at a time. */
class AdminStoreScheduleRequest extends AdminStorePanelRequest
{
    public function rules(): array
    {
        return [
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i|after:start_time',
            'store_id' => 'required',
        ];
    }

    public function messages(): array
    {
        return [
            'end_time.after' => translate('messages.End time must be after the start time'),
        ];
    }
}
