<?php

namespace App\Http\Requests\Admin;

use App\Rules\VideoFile;
use App\Rules\ImageFile;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\ValidationException;
use App\CentralLogics\Helpers;
class AdvertisementStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array|string>
     */
    public function rules()
    {
        return [
            'store_id' => 'required',
            'title.*' => 'max:255',
            'description.*' => 'nullable|max:65000',
            'dates' => 'required',
            'advertisement_type' => 'required|in:video_promotion,store_promotion',
            'cover_image' => ImageFile::rules('required_if:advertisement_type,store_promotion'),
            'profile_image' => ImageFile::rules('required_if:advertisement_type,store_promotion'),
            'video_attachment' => VideoFile::rules('required_if:advertisement_type,video_promotion'),
            'title.0' => 'required',
        ];
    }

    public function messages()
    {
        return [
            'store_id.required' => translate('messages.Please select a store'),
            'video_attachment.required_if' => translate('Your video attachment is missing'),
            'cover_image.required_if' => translate('Your cover image is missing'),
            'profile_image.required_if' => translate('Your profile image is missing'),
            'title.0.required'=>translate('Default title is required'),
        ];
    }

    /**
     * The date range arrives as one `m/d/Y - m/d/Y` string, so the start/end comparison happens
     * here rather than in a rule.
     *
     * The guard matters: an `after` callback runs **even when the rules above have already
     * failed**, so with `dates` absent this used to reach
     * `list($a, $b) = explode(' - ', null)` and die with "Undefined array key 1" — a 500 instead
     * of the `dates.required` message it had already produced. A present-but-malformed value hit
     * the same wall one line later, where `createFromFormat` throws on a format mismatch. Both
     * now fall through to the rule's own error.
     */
    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            // Nothing to say when `dates` is absent — the `required` rule already said it.
            if ($this->dates === null || trim((string) $this->dates) === '') {
                return;
            }

            $range = array_map('trim', explode(' - ', (string) $this->dates));

            // A value that is present but not `m/d/Y - m/d/Y` is a validation error, not a silent
            // pass: the controller splits the same string again and would die on a short array.
            if (count($range) !== 2 || $range[0] === '' || $range[1] === '') {
                $validator->errors()->add('dates', translate('messages.Invalid date range'));

                return;
            }

            try {
                $startDate = Carbon::createFromFormat('m/d/Y', $range[0])->startOfDay();
                $endDate = Carbon::createFromFormat('m/d/Y', $range[1])->endOfDay();
            } catch (\Throwable) {
                $validator->errors()->add('dates', translate('messages.Invalid date range'));

                return;
            }

            if ($startDate < Carbon::today()) {
                $validator->errors()->add('date', translate('messages.Start date must be greater than or equal to today'));
            }

            if ($endDate < $startDate) {
                $validator->errors()->add('date', translate('messages.End date must be greater than start date'));
            }
        });
    }
    protected function failedValidation(Validator $validator)
    {
        $response = response()->json(['errors' => Helpers::error_processor($validator)]);
        throw new ValidationException($validator, $response);
    }
}
