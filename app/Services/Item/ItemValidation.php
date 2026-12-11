<?php

namespace App\Services\Item;

use App\Rules\ImageFile;
use App\Rules\VideoFile;
use App\Services\System\CurrencyService;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The checks on the admin's item screens, moved out of `ItemController` (doc section 134).
 *
 * Each method returns the validator UNEVALUATED, and the controller keeps asking it where it always did. That is the point of a
 * service here and not a FormRequest: `store` and `update` hand a pharmacy request to another controller BEFORE they validate, then add
 * their own "discount must be less than the price" error to the same validator and only then ask `fails()`; the two variation
 * generators use the validator only as a message bag that their loop adds to. A FormRequest validates before the controller body starts,
 * which would validate pharmacy requests that the pharmacy controller owns and change what an invalid request answers.
 * The rules, comments and messages are the controller's, moved verbatim.
 */
class ItemValidation
{
    /** Create an item (non-pharmacy modules). */
    public function store(Request $request): ValidatorContract
    {
        $minimumPrice = app(CurrencyService::class)->minimumStep();

        return Validator::make($request->all(), array_merge([
            'name.0' => 'required',
            'name.*' => 'max:191',
            'category_id' => 'required',
            'image' => ImageFile::rules(Rule::requiredIf(function () use ($request) {
                return Config::get('module.current_module_type') != 'food' && $request?->product_gellary == null;
            })),
            'price' => 'required|numeric|between:' . $minimumPrice . ',999999999999.999',
            'discount' => 'nullable|numeric|min:0',
            'store_id' => 'required',
            'description.*' => 'max:1000',
            'name.0' => 'required',
            'description.0' => 'required',
        ], $this->productVideoValidationRules()), [
            'description.*.max' => translate('messages.Description is too long.') . ' ' . translate('messages.Character limit') . ': 1000',
            'name.0.required' => translate('messages.Item name required'),
            'category_id.required' => translate('messages.Category required'),
            'image.required' => translate('messages.Thumbnail image is required'),
            'name.0.required' => translate('Default name is required'),
            'description.0.required' => translate('Default description is required'),
        ]);
    }

    /** Edit an item (non-pharmacy modules). */
    public function update(Request $request): ValidatorContract
    {
        $minimumPrice = app(CurrencyService::class)->minimumStep();

        return Validator::make($request->all(), array_merge([
            'name' => 'array',
            'name.0' => 'required',
            'name.*' => 'max:191',
            'category_id' => 'required',
            'price' => 'required|numeric|between:' . $minimumPrice . ',999999999999.999',
            'store_id' => 'required',
            'description' => 'array',
            'description.*' => 'max:1000',
            'discount' => 'nullable|numeric|min:0',
            'name.0' => 'required',
            'description.0' => 'required',
        ], $this->productVideoValidationRules()), [
            'description.*.max' => translate('messages.Description is too long.') . ' ' . translate('messages.Character limit') . ': 1000',
            'category_id.required' => translate('messages.Category required'),
            'name.0.required' => translate('Default name is required'),
            'description.0.required' => translate('Default description is required'),
        ]);
    }

    /** The food variation generator: only a message bag its loop adds to. */
    public function foodVariations(Request $request): ValidatorContract
    {
        return Validator::make($request->all(), [
            'options' => 'required',
        ]);
    }

    /** The attribute variation generator: only a message bag its loop adds to. */
    public function variationChoice(Request $request): ValidatorContract
    {
        return Validator::make($request->all(), [
            'choice' => 'required',
        ]);
    }

    private function productVideoValidationRules(): array
    {
        return [
            'video_upload_type' => 'nullable|in:file,link',
            'video' => VideoFile::rules('nullable', $this->productVideoMaxSizeKb()),
            'video_link' => ['nullable', $this->videoLinkRule()],
            'remove_video' => 'nullable|in:0,1',
        ];
    }

    private function productVideoMaxSizeKb(): int
    {
        return app(ProductVideoService::class)->maxUploadSizeMb() * 1024;
    }

    private function videoLinkRule(): \Closure
    {
        return function ($attribute, $value, $fail) {
            if (! $value) {
                return;
            }

            if (! filter_var($value, FILTER_VALIDATE_URL)) {
                $fail('Please enter a valid video link.');
                return;
            }

            $scheme = strtolower(parse_url($value, PHP_URL_SCHEME) ?? '');
            if (! in_array($scheme, ['http', 'https'])) {
                $fail('Please enter a valid video link.');
            }
        };
    }
}
