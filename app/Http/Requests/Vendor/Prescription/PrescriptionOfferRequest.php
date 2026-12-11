<?php

namespace App\Http\Requests\Vendor\Prescription;

use App\Http\Requests\BaseRequest;
use App\Services\Prescription\PrescriptionOfferService;
use App\Support\Vendor\StoreContext;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

class PrescriptionOfferRequest extends BaseRequest
{
    public function authorize(): bool
    {
        return StoreContext::store()?->module_type === 'pharmacy';
    }

    protected function failedAuthorization(): void
    {
        throw new HttpResponseException($this->responseFormatter(
            config: config('response.forbidden_403'),
            errors: [['code' => 'pharmacy-only', 'message' => translate('messages.Prescription requests are only for pharmacy stores')]],
        ));
    }

    public function rules(): array
    {
        return [
            'available' => 'nullable|array|max:50',
            'available.*.item_id' => 'required|integer',
            'available.*.variant' => 'nullable|string|max:191',
            'available.*.quantity' => 'required|integer|min:1|max:99999',
            'unavailable' => 'nullable|array|max:50',
            'unavailable.*.item_id' => 'nullable|integer',
            'unavailable.*.variant' => 'nullable|string|max:191',
            'unavailable.*.name' => 'required_without:unavailable.*.item_id|nullable|string|max:191',
            'unavailable.*.alternatives' => 'nullable|array|max:10',
            'unavailable.*.alternatives.*.item_id' => 'required|integer',
            'unavailable.*.alternatives.*.variant' => 'nullable|string|max:191',
            'unavailable.*.alternatives.*.quantity' => 'required|integer|min:1|max:99999',
        ];
    }

    public function messages(): array
    {
        return [
            'unavailable.*.name.required_without' => translate('messages.Type the name of each unavailable medicine'),
            'available.max' => translate('messages.You can add at most 50 available medicines'),
            'unavailable.max' => translate('messages.You can add at most 50 unavailable medicines'),
            'unavailable.*.alternatives.max' => translate('messages.You can add at most 10 alternatives for one medicine'),
        ];
    }

    protected function prepareForValidation(): void
    {
        foreach (['available', 'unavailable'] as $key) {
            if (is_string($this->input($key))) {
                $this->merge([$key => json_decode($this->input($key), true) ?? []]);
            }
        }
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->available() === [] && array_merge(...array_column($this->unavailable(), 'alternatives')) === []) {
                $validator->errors()->add('available', translate('messages.Add at least one available medicine or an alternative'));

                return;
            }

            $storeId = (int) StoreContext::id();
            $seen = [];
            $sellable = [...array_map(fn ($line) => [$line, 'available'], $this->available())];

            foreach ($this->unavailable() as $line) {
                if ($line['item_id'] && ! app(PrescriptionOfferService::class)->sellsItem($storeId, $line['item_id'])) {
                    $validator->errors()->add('unavailable', translate('messages.You can only add medicines your store sells'));

                    return;
                }

                // A named variant has to be one the listing carries: an unknown one would leave
                // createLine() with no snapshot, saving the line without its medicine.
                if ($line['item_id'] && $line['variant'] !== null
                    && ! app(PrescriptionOfferService::class)->listingLine($storeId, $line['item_id'], $line['variant'], requireVariant: false)) {
                    $validator->errors()->add('unavailable', translate('messages.Choose a valid variant for each medicine that has variants'));

                    return;
                }

                foreach ($line['alternatives'] as $alternative) {
                    $sellable[] = [$alternative, 'alternative'];
                }
            }

            foreach ($sellable as [$line, $type]) {
                $listing = app(PrescriptionOfferService::class)->listingLine($storeId, $line['item_id'], $line['variant']);
                $key = $line['item_id'].'|'.$line['variant'];

                $error = match (true) {
                    $listing === null && app(PrescriptionOfferService::class)->sellsItem($storeId, $line['item_id']) => translate('messages.Choose a valid variant for each medicine that has variants'),
                    $listing === null => translate('messages.You can only add medicines your store sells'),
                    $type === 'available' && $listing['stock'] < 1 => translate('messages.Out of stock, add it as unavailable instead').': '.$listing['name'],
                    $line['quantity'] > $listing['stock'] => translate('messages.Quantity is more than your stock').': '.$listing['name'].' ('.$listing['stock'].')',
                    isset($seen[$key]) => translate('messages.Added more than once').': '.$listing['name'],
                    default => null,
                };

                if ($error) {
                    $validator->errors()->add($type, $error);

                    return;
                }

                $seen[$key] = true;
            }
        });
    }

    public function available(): array
    {
        return array_map(fn ($line) => $this->sellableLine($line), (array) $this->input('available', []));
    }

    public function unavailable(): array
    {
        // The variant is kept so an unavailable line records which variant was asked for (and its
        // price); it used to be dropped here, so every one priced at the listing's base price.
        return array_map(fn ($line) => [
            'item_id' => is_numeric($line['item_id'] ?? null) ? (int) $line['item_id'] : null,
            'variant' => is_numeric($line['item_id'] ?? null) && ($line['variant'] ?? '') !== '' ? (string) $line['variant'] : null,
            'name' => isset($line['name']) ? trim((string) $line['name']) : null,
            'alternatives' => array_map(fn ($alternative) => $this->sellableLine($alternative), (array) ($line['alternatives'] ?? [])),
        ], (array) $this->input('unavailable', []));
    }

    private function sellableLine(mixed $line): array
    {
        $variant = $line['variant'] ?? null;

        return [
            'item_id' => (int) ($line['item_id'] ?? 0),
            'variant' => $variant === '' ? null : $variant,
            'quantity' => (int) ($line['quantity'] ?? 0),
        ];
    }
}
