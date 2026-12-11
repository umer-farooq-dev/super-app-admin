<?php

namespace App\Http\Requests\Pharmacy;

use App\CentralLogics\Helpers;
use Illuminate\Contracts\Validation\Validator;
use App\Rules\ImageFile;
use App\Rules\VideoFile;
use App\Traits\Api\ApiValidationEnvelopeTrait;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PharmacyItemRequest extends FormRequest
{
    use ApiValidationEnvelopeTrait;

    /** Most characters a long description may show. The form's counter reads this too. */
    public const DESCRIPTION_MAX_CHARS = 1000;

    /**
     * The length a reader sees: tags stripped, entities decoded and runs of whitespace (the editor's
     * line breaks, &nbsp;) counted as one space -- the same count the form's counter makes, so the
     * two never disagree on where the limit falls. A long description is HTML from the rich editor.
     */
    public static function visibleLength(?string $html): int
    {
        $text = html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return mb_strlen(trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text)));
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $itemId = $this->route('id') ?? $this->input('id');

        return [
            'lang' => 'required|array',
            'name' => 'required|array',
            'name.0' => [
                'required',
                'string',
                'max:191',
                Rule::unique('items', 'name')->where('module_id', $this->moduleId())->ignore($itemId),
            ],
            'name.*' => 'nullable|string|max:191',
            'short_description' => 'required|array',
            'short_description.0' => 'required|string|max:300',
            'short_description.*' => 'nullable|string|max:300',
            'description' => 'nullable|array',
            'description.*' => ['nullable', 'string', 'max:65000', function (string $attribute, mixed $value, \Closure $fail) {
                if (self::visibleLength($value) > self::DESCRIPTION_MAX_CHARS) {
                    $fail(translate('messages.Long description may not be longer than').' '.self::DESCRIPTION_MAX_CHARS.' '.translate('messages.characters'));
                }
            }],
            'category_id' => ['required', Rule::exists('categories', 'id')->where('module_id', $this->moduleId())],
            'sub_category_id' => ['nullable', Rule::exists('categories', 'id')->where('module_id', $this->moduleId())],
            'strength' => 'required|string|max:100',
            'condition_id' => ['nullable', Rule::exists('common_conditions', 'id')],
            'manufacturer' => 'nullable|string|max:191',
            'medicine_form_id' => ['nullable', Rule::exists('medicine_forms', 'id')->where('status', 1)],
            'generic_name' => 'nullable|string|max:191',
            'basic' => 'nullable|boolean',
            'is_prescription_required' => 'nullable|boolean',
            'unit' => ['nullable', Rule::exists('units', 'id')],
            'unit_value' => 'nullable|string|max:191',
            'price' => 'required|numeric|between:'.Helpers::getDecimalPlaces().',999999999',
            'image' => ImageFile::rules($itemId ? 'nullable' : 'required'),
            'item_images' => 'nullable|array|max:5',
            'item_images.*' => ImageFile::rules(),
            'removed_images' => 'nullable|array',
            'removed_images.*' => 'string',
            'video_upload_type' => 'nullable|in:file,link',
            'video' => VideoFile::rules('nullable', Helpers::productVideoMaxUploadSizeMb() * 1024),
            'video_link' => 'nullable|url|max:500',
            'remove_video' => 'nullable|boolean',
            'tax_ids' => 'nullable|array',
            'tax_ids.*' => addon_published_status('TaxModule') ? ['integer', Rule::exists('taxes', 'id')->where('is_active', 1)] : 'integer',
            'meta_title' => 'nullable|string|max:100',
            'meta_description' => 'nullable|string|max:200',
            'meta_image' => ImageFile::rules(),
            'meta_image_deleted' => 'nullable|boolean',
            'attribute_id' => 'nullable|array',
            'attribute_id.*' => [Rule::exists('attributes', 'id')],
            'choice_no' => 'nullable|array',
            'choice' => 'nullable|array',
            'alternative_ids' => 'nullable|array',
            'alternative_ids.*' => ['integer', 'distinct', Rule::notIn([$itemId]), Rule::exists('items', 'id')->whereNull('store_id')->where('module_id', $this->moduleId())->where('is_approved', 1)->where(fn ($query) => $query->where('status', 1)->when($itemId, fn ($saved) => $saved->orWhereIn('id', DB::table('item_alternatives')->where('item_id', $itemId)->select('alternative_item_id'))))],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('translations') && ! $this->has('name')) {
            $rows = collect(is_array($this->input('translations')) ? $this->input('translations') : (json_decode((string) $this->input('translations'), true) ?: []));
            $locales = $rows->pluck('locale')->filter()->unique()->values()->all();
            $value = fn ($locale, $key) => data_get($rows->first(fn ($row) => data_get($row, 'locale') === $locale && data_get($row, 'key') === $key), 'value');

            $fields = ['lang' => array_merge(['default'], $locales)];

            foreach (['name', 'short_description', 'description'] as $key) {
                $fields[$key] = array_merge([$value($locales[0] ?? null, $key)], array_map(fn ($locale) => $value($locale, $key), $locales));
            }

            $this->merge($fields);
        }

        foreach ($this->all() as $key => $value) {
            if (is_string($value) && preg_match('/^(choice_no|choice|choice_options_\w+|attribute_id|tax_ids|alternative_ids)$/', $key) && is_array($decoded = json_decode($value, true))) {
                $this->merge([$key => $decoded]);
            }
        }
    }

    public function messages(): array
    {
        return [
            'name.0.required' => translate('messages.Default name is required'),
            'short_description.0.required' => translate('messages.Default short description is required'),
            'category_id.required' => translate('messages.Category is required'),
            'strength.required' => translate('messages.Strength is required'),
            'price.required' => translate('messages.Base price is required'),
            'image.required' => translate('messages.Item thumbnail is required'),
            'name.0.unique' => translate('messages.A medicine with this name already exists'),
            'alternative_ids.*.exists' => translate('messages.Alternatives must be active, approved medicines of this module'),
            'alternative_ids.*.not_in' => translate('messages.A medicine cannot be its own alternative'),
            'alternative_ids.*.distinct' => translate('messages.The same alternative medicine is added more than once'),
            'tax_ids.*.exists' => translate('messages.Selected tax is not active'),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            foreach ($this->choiceOptions() as $choice) {
                if ($choice['options'] === []) {
                    $validator->errors()->add('choice_options', translate('messages.Attribute choice option value can not be null'));

                    return;
                }
            }

            foreach ($this->variations() as $variation) {
                if (! is_numeric($variation['price']) || $variation['price'] < Helpers::getDecimalPlaces() || $variation['price'] > 999999999999.999) {
                    $validator->errors()->add('variations', translate('messages.Every variant needs a valid base price'));

                    return;
                }

                if (filter_var($variation['stock'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 99999999]]) === false) {
                    $validator->errors()->add('variations', translate('messages.Every variant needs a valid stock'));

                    return;
                }
            }
        });
    }

    public function choiceOptions(): array
    {
        return collect((array) $this->input('choice_no', []))->values()->filter(fn ($no) => is_scalar($no))->map(fn ($no, $index) => [
            'name' => 'choice_'.$no,
            'title' => is_scalar($this->input('choice.'.$index)) ? $this->input('choice.'.$index) : null,
            'options' => array_values(array_filter(array_map('trim', explode(',', implode(',', array_filter((array) $this->input('choice_options_'.$no, []), 'is_scalar')))))),
        ])->values()->all();
    }

    public function variations(): array
    {
        $options = array_filter(array_column($this->choiceOptions(), 'options'));

        if ($options === []) {
            return [];
        }

        return collect(Helpers::combinations($options))->map(function (array $combination) {
            $type = implode('-', array_map(fn ($value) => str_replace(' ', '', $value), $combination));

            $key = str_replace('.', '_', $type);

            return [
                'type' => $type,
                'price' => $this->input('price_'.$key),
                'stock' => $this->withVariantStock() ? $this->input('stock_'.$key, 0) : 0,
            ];
        })->all();
    }

    protected function moduleId(): int
    {
        return (int) Config::get('module.current_module_id');
    }

    protected function withVariantStock(): bool
    {
        return false;
    }

    public function payload(): array
    {
        return [
            'lang' => $this->input('lang', []),
            'name' => $this->input('name', []),
            'short_description' => $this->input('short_description', []),
            'description' => $this->input('description', []),
            'category_id' => (int) $this->input('category_id'),
            'sub_category_id' => $this->filled('sub_category_id') ? (int) $this->input('sub_category_id') : null,
            'strength' => $this->input('strength'),
            'condition_id' => $this->input('condition_id'),
            'manufacturer' => $this->input('manufacturer'),
            'medicine_form_id' => $this->input('medicine_form_id'),
            'generic_name' => trim((string) $this->input('generic_name')),
            'is_basic' => $this->boolean('basic'),
            'is_prescription_required' => $this->boolean('is_prescription_required'),
            'unit_id' => $this->input('unit'),
            'unit_value' => $this->input('unit_value'),
            'price' => (float) $this->input('price'),
            'image' => $this->file('image'),
            'item_images' => $this->file('item_images', []),
            'removed_images' => $this->input('removed_images', []),
            'video_upload_type' => $this->input('video_upload_type', 'file'),
            'video' => $this->file('video'),
            'video_link' => $this->input('video_link'),
            'remove_video' => $this->boolean('remove_video'),
            'alternative_ids' => array_map('intval', $this->input('alternative_ids', [])),
            'attribute_ids' => array_map('intval', $this->input('choice_no', [])),
            'choice_options' => $this->choiceOptions(),
            'variations' => array_map(fn ($variation) => array_merge($variation, ['price' => (float) $variation['price'], 'stock' => 0]), $this->variations()),
            'tax_ids' => array_map('intval', $this->input('tax_ids', [])),
            'meta_title' => $this->input('meta_title'),
            'meta_description' => $this->input('meta_description'),
            'meta_image' => $this->file('meta_image'),
            'meta_image_deleted' => $this->boolean('meta_image_deleted'),
            'meta_options' => $this->only([
                'meta_index', 'meta_no_follow', 'meta_no_image_index', 'meta_no_archive', 'meta_no_snippet',
                'meta_max_snippet', 'meta_max_snippet_value', 'meta_max_video_preview', 'meta_max_video_preview_value',
                'meta_max_image_preview', 'meta_max_image_preview_value',
            ]),
        ];
    }
}
