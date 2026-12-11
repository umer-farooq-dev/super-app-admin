<?php

namespace Modules\Rental\Http\Requests\Vendor\Store;

use App\CentralLogics\Helpers;
use App\Http\Requests\BaseRequest;
use App\Traits\Api\ApiRequestContextTrait;
use Modules\Rental\Http\Requests\Concerns\ValidatesProviderFlows;

/**
 * The vendor app's Store Config save. Every field is optional: what isn't sent keeps its saved
 * value (pickup zones, GST, pickup time, names...), so the app's separate calls don't wipe each
 * other. When translations are sent the default name must be filled.
 */
class BusinessSetupUpdateRequest extends BaseRequest
{
    use ApiRequestContextTrait;
    use ValidatesProviderFlows;

    /** Store columns the translation rows fill, in the order older app builds send them. */
    private const TRANSLATED_COLUMNS = ['name', 'address', 'meta_title', 'meta_description'];

    /** The robots flags of the store's meta data (`stores.meta_data`), as the panel form and the core vendor API send them. */
    private const META_FLAGS = [
        'meta_index', 'meta_no_follow', 'meta_no_image_index', 'meta_no_archive', 'meta_no_snippet',
        'meta_max_snippet', 'meta_max_snippet_value', 'meta_max_video_preview', 'meta_max_video_preview_value',
        'meta_max_image_preview', 'meta_max_image_preview_value',
    ];

    private const PICKUP_TIME_FIELDS = ['minimum_pickup_time', 'maximum_pickup_time', 'pickup_time_type'];

    public function rules(): array
    {
        $pickupTime = [];
        foreach (self::pickupTimeRules(...self::PICKUP_TIME_FIELDS) as $field => $rule) {
            // The three go together: sending one needs the other two.
            $others = implode(',', array_diff(self::PICKUP_TIME_FIELDS, [$field]));
            $pickupTime[$field] = 'required_with:'.$others.'|'.str_replace('required|', '', $rule);
        }

        return [
            'contact_number' => $this->phoneRule('sometimes|required', unique: 'stores,phone,' . $this->vendorStoreId($this)),
            'schedule_trip' => 'sometimes|required|boolean',
            'gst_status' => 'sometimes|nullable|boolean',
            'gst' => 'required_if:gst_status,1|nullable|string|max:191',
            ...$pickupTime,
            'pickup_zone_id' => 'sometimes|nullable',
            'logo' => $this->imageRule(),
            'cover_photo' => $this->imageRule(),
            'meta_image' => $this->imageRule(),
            'meta_title' => 'sometimes|nullable|string|max:100',
            'meta_description' => 'sometimes|nullable|string|max:200',
            'meta_max_snippet_value' => 'sometimes|nullable|integer|min:0',
            'meta_max_video_preview_value' => 'sometimes|nullable|integer|min:0',
            'translations' => 'sometimes|array',
        ];
    }

    public function messages(): array
    {
        return [
            ...self::pickupTimeMessages('minimum_pickup_time', 'maximum_pickup_time'),
            'gst.required_if' => translate('GST can not be empty'),
            'translations.array' => translate('messages.Name and address in english is required'),
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($this->has('translations') && trim((string) $this->translatedValue('name')) === '') {
                $validator->errors()->add('translations', translate('messages.Store name is required'));
            }
        });
    }

    public function payload(): array
    {
        $store = $this->vendorStore($this);
        $columns = [];

        if ($this->has('translations')) {
            foreach (self::TRANSLATED_COLUMNS as $column) {
                if (($value = $this->translatedValue($column, true)) !== false) {
                    $columns[$column] = $value;
                }
            }
        }
        // Sent on their own (as the core vendor API takes them), these win over the same keys inside `translations`.
        foreach (['meta_title', 'meta_description'] as $column) {
            if ($this->has($column)) {
                $columns[$column] = $this->input($column);
            }
        }
        // The flags go together: sending any of them saves them all (an unsent one is off), as the panel does.
        if ($this->hasAny(self::META_FLAGS)) {
            $columns['meta_data'] = Helpers::formatMetaData($this->all(), $store?->meta_data);
        }
        if ($this->has('contact_number')) {
            $columns['phone'] = $this->input('contact_number');
        }
        if ($this->has('schedule_trip')) {
            $columns['schedule_order'] = $this->input('schedule_trip');
        }
        if ($this->has('gst_status') || $this->has('gst')) {
            $columns['gst'] = json_encode([
                'status' => $this->has('gst_status') ? $this->input('gst_status') : (int) $store?->gst_status,
                'code' => $this->has('gst') ? $this->input('gst') : $store?->gst_code,
            ]);
        }
        if ($this->has('minimum_pickup_time')) {
            $columns['delivery_time'] = $this->input('minimum_pickup_time') . '-' . $this->input('maximum_pickup_time') . ' ' . $this->input('pickup_time_type');
        }
        if ($this->has('pickup_zone_id')) {
            $columns['pickup_zone_id'] = $this->input('pickup_zone_id') ?? json_encode([]);
        }

        return [
            'store' => $columns,
            'translations' => $this->has('translations') ? $this->translationRows($this) : [],
            'logo_file' => $this->hasFile('logo') ? $this->file('logo') : null,
            'cover_photo_file' => $this->hasFile('cover_photo') ? $this->file('cover_photo') : null,
            'meta_image_file' => $this->hasFile('meta_image') ? $this->file('meta_image') : null,
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('translations')) {
            $this->merge(['translations' => $this->translationRows($this)]);
        }
    }

    /**
     * The default-language value of a store column: the first row keyed by it, else the row at its
     * place in the older positional shape. With $orMissing, false when the request has neither.
     */
    private function translatedValue(string $column, bool $orMissing = false): mixed
    {
        $rows = $this->translationRows($this);

        foreach ($rows as $row) {
            if (is_array($row) && ($row['key'] ?? null) === $column) {
                return $row['value'] ?? null;
            }
        }

        $index = array_search($column, self::TRANSLATED_COLUMNS, true);
        $row = $rows[$index] ?? null;
        if (is_array($row) && ! in_array($row['key'] ?? null, self::TRANSLATED_COLUMNS, true)) {
            return $row['value'] ?? null;
        }

        return $orMissing ? false : null;
    }
}
