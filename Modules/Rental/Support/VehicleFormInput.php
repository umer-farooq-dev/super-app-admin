<?php

namespace Modules\Rental\Support;

use App\Models\Store;
use App\Rules\ImageFile;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * Field rules of the vehicle form (step 1 and the SEO step), shared by the admin and vendor
 * panels so the two can't drift apart again; step 2 is VehiclePricingInput.
 */
class VehicleFormInput
{
    public const NAME_MAX = 255;

    /** Matches the core item form; the column itself is TEXT. */
    public const DESCRIPTION_MAX = 1000;

    public const META_TITLE_MAX = 100;

    public const META_DESCRIPTION_MAX = 200;

    public const DOCUMENT_MIMES = 'pdf,jpg,jpeg,png';

    /**
     * Thumbnail and gallery images: the formats in IMAGE_FORMAT (jpeg, jpg, png, gif, webp), at most
     * 1 MB each. The form hints, the `accept` lists and the page scripts read these same values.
     */
    public const IMAGE_MAX_MB = 1;

    /** Highest bag count accepted (the column is an unsigned small integer). */
    public const BAG_CAPACITY_MAX = 65535;

    /** Longest VIN or plate; also the longest row the duplicate check bothers to compare. */
    public const IDENTITY_MAX = 255;

    /**
     * @param int|null $vehicleId    on update: the vehicle's own VIN / plate rows don't clash with themselves
     * @param bool     $withProvider the admin form picks the provider; the vendor form is the vendor's own store
     * @param array    $keep         ids still accepted when inactive on update: ['provider_id' => .., 'brand_id' => .., 'category_id' => ..]
     */
    public static function rules(Request $request, ?int $vehicleId = null, bool $withProvider = true, array $keep = []): array
    {
        $defaultIndex = array_search('default', (array) $request->input('lang', []), true);
        $defaultIndex = $defaultIndex === false ? 0 : $defaultIndex;

        $rules = [
            'name' => 'required|array',
            'name.*' => 'nullable|string|max:'.self::NAME_MAX,
            // TrimStrings has already turned a spaces-only name into null.
            "name.{$defaultIndex}" => 'required|string|max:'.self::NAME_MAX,
            'lang' => 'required|array',
            'description' => 'nullable|array',
            'description.*' => 'nullable|string|max:'.self::DESCRIPTION_MAX,
            'brand_id' => ['required', 'integer', self::activeOrKept('vehicle_brands', $keep['brand_id'] ?? null)],
            'category_id' => ['required', 'integer', self::activeOrKept('vehicle_categories', $keep['category_id'] ?? null)],
            'model' => 'required|string|max:255',
            'type' => 'required|string|max:255',
            'engine_capacity' => 'nullable|numeric|gt:0',
            'engine_power' => 'nullable|numeric|gt:0',
            'seating_capacity' => 'required|integer|min:1',
            'fuel_type' => 'required|string|max:50',
            'transmission_type' => 'required|string|max:50',
            ...self::identityRules($vehicleId),
            ...VehiclePricingInput::rules(),
            // Required on the panel forms (asterisk); the vendor app API keeps it optional.
            'bag_capacity' => 'required|integer|min:1|max:'.self::BAG_CAPACITY_MAX,
            'tag' => 'nullable|array',
            'tag.*' => 'string|max:50',
            'thumbnail' => ImageFile::rules($vehicleId ? 'nullable' : 'required', self::IMAGE_MAX_MB * 1024),
            'images' => 'nullable|array',
            // Plain rules here: ImageFile re-validates under the attribute name, and "images.0" reads
            // as a nested key there, so it would pass anything.
            'images.*' => 'image|mimes:'.IMAGE_FORMAT_FOR_VALIDATION.'|max:'.(self::IMAGE_MAX_MB * 1024),
            'documents' => 'nullable|array',
            'documents.*' => 'file|mimes:'.self::DOCUMENT_MIMES.'|max:'.(MAX_FILE_SIZE * 1024),
            ...self::metaRules(),
            // SEO data is optional on vehicle add / edit; the provider SEO tab still requires it.
            'meta_title' => 'nullable|string|max:'.self::META_TITLE_MAX,
            'meta_description' => 'nullable|string|max:'.self::META_DESCRIPTION_MAX,
        ];

        if ($withProvider) {
            $rules['provider_id'] = ['required', 'integer', self::rentalProviderRule($keep['provider_id'] ?? null)];
        }

        return $rules;
    }

    /**
     * The VIN and plate rules, shared by save and the wizard's pre-check on Next, so the two can't
     * disagree. On update the vehicle's own rows don't clash with themselves.
     */
    public static function identityRules(?int $vehicleId = null): array
    {
        $unique = fn (string $column) => Rule::unique('vehicle_identities', $column)
            ->when($vehicleId, fn ($rule) => $rule->where(fn ($query) => $query->where('vehicle_id', '!=', $vehicleId)));

        return [
            'vehicle' => 'required|array',
            'vehicle.vin_number' => 'required|array|min:1',
            'vehicle.license_plate_number' => 'required|array|min:1',
            'vehicle.vin_number.*' => ['bail', 'required', 'string', 'max:'.self::IDENTITY_MAX, self::plainRow('vin_number'), 'distinct:ignore_case', $unique('vin_number')],
            'vehicle.license_plate_number.*' => ['bail', 'required', 'string', 'max:'.self::IDENTITY_MAX, self::plainRow('license_plate_number'), 'distinct:ignore_case', $unique('license_plate_number')],
        ];
    }

    /**
     * Guards `distinct:ignore_case`, which crashes (a 500) on invalid UTF-8 in the value and on an
     * empty-array sibling row, with the stock "must be a string" message. It also refuses two rows
     * the database treats as one (accent variants: the column is utf8mb4_unicode_ci), which
     * `distinct` compares too literally to see; that reuses the `distinct` message.
     */
    private static function plainRow(string $column): ValidationRule
    {
        $repeated = $column === 'vin_number'
            ? translate('messages.The same VIN number is entered twice')
            : translate('messages.The same license plate number is entered twice');

        return new class($column, self::foldIdentity(...), $repeated) implements DataAwareRule, ValidationRule {
            private array $data = [];

            /** @var array<string, string>|null folded rows by key; built once per validation */
            private ?array $folded = null;

            private array $counts = [];

            private bool $hasArray = false;

            public function __construct(private string $column, private Closure $fold, private string $repeated)
            {
            }

            public function setData(array $data): static
            {
                // Called once per row with the same data: keep the folded rows until the data changes.
                if ($data !== $this->data) {
                    $this->data = $data;
                    $this->folded = null;
                }

                return $this;
            }

            public function validate(string $attribute, mixed $value, Closure $fail): void
            {
                $this->indexRows();

                if ($this->hasArray || ! mb_check_encoding((string) $value, 'UTF-8')) {
                    $fail('validation.string')->translate();

                    return;
                }

                $own = Str::afterLast($attribute, '.');
                $folded = $this->folded[$own] ?? ($this->fold)($value);
                $same = $this->counts[$folded] ?? 0;

                if ($same > (isset($this->folded[$own]) ? 1 : 0)) {
                    $fail($this->repeated);
                }
            }

            /** Folds each row once; rows over the limit fail their own `max` and are not folded. */
            private function indexRows(): void
            {
                if ($this->folded !== null) {
                    return;
                }

                $this->folded = [];
                $this->hasArray = false;
                foreach ((array) data_get($this->data, "vehicle.{$this->column}") as $key => $row) {
                    if (is_array($row)) {
                        $this->hasArray = true;
                    } elseif (is_string($row) && mb_strlen($row) <= VehicleFormInput::IDENTITY_MAX && mb_check_encoding($row, 'UTF-8')) {
                        $this->folded[(string) $key] = ($this->fold)($row);
                    }
                }
                $this->counts = array_count_values($this->folded);
            }
        };
    }

    /**
     * How the database compares a VIN or plate: accents and case don't count. Only combining marks
     * are dropped (no transliteration, so Bangla or Arabic plates never collapse into each other).
     * Without the intl extension the accents are kept, i.e. the plain case-insensitive match.
     */
    private static function foldIdentity(string $value): string
    {
        if (class_exists(\Normalizer::class)) {
            $value = \Normalizer::normalize($value, \Normalizer::FORM_D) ?: $value;
            $value = preg_replace('/[\x{0300}-\x{036F}]/u', '', $value) ?? $value;
        }

        return mb_strtolower($value);
    }

    /**
     * The SEO step. Title and description are required once the step is part of the request (the
     * web wizard always sends it); a client that doesn't send it at all is left alone.
     */
    public static function metaRules(): array
    {
        return [
            'meta_title' => 'sometimes|required|string|max:'.self::META_TITLE_MAX,
            'meta_description' => 'sometimes|required|string|max:'.self::META_DESCRIPTION_MAX,
            'meta_image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            // Only read while its box is ticked; -1 means "no limit" to search engines.
            'meta_max_snippet_value' => 'exclude_unless:meta_max_snippet,1|required|integer|min:-1',
            'meta_max_video_preview_value' => 'exclude_unless:meta_max_video_preview,1|required|integer|min:-1',
        ];
    }

    public static function messages(): array
    {
        return [
            'name.*.required' => translate('messages.Vehicle name is required'),
            'name.*.max' => translate('messages.Vehicle name may not be longer than :max characters'),
            'description.*.max' => translate('messages.Short description may not be longer than :max characters'),
            'provider_id.exists' => translate('messages.Select an active, approved rental provider'),
            'brand_id.exists' => translate('messages.Select an active brand'),
            'category_id.exists' => translate('messages.Select an active category'),
            'engine_capacity.gt' => translate('messages.Engine capacity must be greater than 0'),
            'engine_power.gt' => translate('messages.Engine power must be greater than 0'),
            'bag_capacity.required' => translate('messages.Bag capacity is required'),
            'bag_capacity.integer' => translate('messages.Bag capacity must be a whole number of 1 or more'),
            'bag_capacity.min' => translate('messages.Bag capacity must be a whole number of 1 or more'),
            'seating_capacity.integer' => translate('messages.Seating capacity must be a whole number of 1 or more'),
            'seating_capacity.min' => translate('messages.Seating capacity must be a whole number of 1 or more'),
            'vehicle.vin_number.required' => translate('messages.VIN number is required'),
            'vehicle.license_plate_number.required' => translate('messages.License plate number is required'),
            'vehicle.vin_number.*.required' => translate('messages.VIN number is required'),
            'vehicle.license_plate_number.*.required' => translate('messages.License plate number is required'),
            'vehicle.vin_number.*.distinct' => translate('messages.The same VIN number is entered twice'),
            'vehicle.license_plate_number.*.distinct' => translate('messages.The same license plate number is entered twice'),
            'vehicle.vin_number.*.unique' => translate('messages.The VIN number has already been taken'),
            'vehicle.license_plate_number.*.unique' => translate('messages.The license plate number has already been taken'),
            'images.*.image' => translate('messages.Image must be a valid image file'),
            'images.*.mimes' => translate('messages.Image must be in format').': '.IMAGE_FORMAT,
            'images.*.max' => translate('messages.Image must be less than').' '.self::IMAGE_MAX_MB.'mb',
            'documents.*.mimes' => translate('messages.Vehicle documents must be PDF, JPG, JPEG or PNG files'),
            'meta_title.required' => translate('messages.Meta title is required'),
            'meta_description.required' => translate('messages.Meta description is required'),
            'meta_image.mimes' => translate('messages.Meta image must be a JPG, PNG or WEBP file'),
            'meta_image.max' => translate('messages.Meta image may not be larger than 2 MB'),
        ];
    }

    /** Readable field names, so "vehicle.vin_number.2" reads as "VIN number". */
    public static function attributes(): array
    {
        return [
            'name.*' => translate('messages.Vehicle name'),
            'description.*' => translate('messages.Short description'),
            'vehicle.vin_number.*' => translate('messages.VIN number'),
            'vehicle.license_plate_number.*' => translate('messages.License plate number'),
            'documents.*' => translate('messages.Vehicle documents'),
            'meta_max_snippet_value' => translate('messages.Max snippet'),
            'meta_max_video_preview_value' => translate('messages.Max video preview'),
        ];
    }

    /**
     * Stores the admin may put a vehicle under: active, approved and in a rental module. The
     * vehicle's current provider stays accepted on update even if it has since been switched off.
     */
    public static function rentalProviderRule(?int $keepId = null): Exists
    {
        return Rule::exists('stores', 'id')->where(function ($query) use ($keepId) {
            $query->where(function ($query) {
                $query->where('status', 1)
                    ->where('approval_status', Store::APPROVAL_APPROVED)
                    ->whereIn('module_id', DB::table('modules')->where('module_type', 'rental')->select('id'));
            });
            if ($keepId) {
                $query->orWhere('id', $keepId);
            }
        });
    }

    /** The providers the admin form lists, with what each may price (see VehiclePricingInput::allowedTypes). */
    public static function rentalProviders(?int $keepId = null)
    {
        return Store::query()
            ->with('storeConfig')
            ->where(function ($query) use ($keepId) {
                $query->where(function ($query) {
                    $query->where('status', 1)->approved()
                        ->whereIn('module_id', DB::table('modules')->where('module_type', 'rental')->select('id'));
                });
                if ($keepId) {
                    $query->orWhere('id', $keepId);
                }
            })
            ->latest()->get(['id', 'name', 'status', 'approval_status', 'module_id', 'zone_id']);
    }

    private static function activeOrKept(string $table, ?int $keepId): Exists
    {
        return Rule::exists($table, 'id')->where(function ($query) use ($keepId) {
            $query->where('status', 1);
            if ($keepId) {
                $query->orWhere('id', $keepId);
            }
        });
    }
}
