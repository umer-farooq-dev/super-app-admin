<?php

namespace App\Http\Requests\Customer\Prescription;

use App\Http\Requests\BaseRequest;
use App\Rules\ImageFile;
use App\Rules\PhoneNumber;
use App\Services\Prescription\PrescriptionRequestService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Support\Arr;

class PrescriptionRequestStoreRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'order_type' => 'required|in:delivery,take_away',
            'images' => 'nullable|array|max:'.PrescriptionRequestService::MAX_IMAGES,
            'images.*' => ImageFile::rules('required'),
            'saved_images' => 'nullable|array|max:'.PrescriptionRequestService::MAX_IMAGES,
            'saved_images.*' => 'required|string|max:191',
            'instructions' => 'nullable|string|max:1000',
            'address' => 'required_if:order_type,delivery|nullable|string|max:500',
            'latitude' => 'required_if:order_type,delivery|nullable|numeric|between:-90,90',
            'longitude' => 'required_if:order_type,delivery|nullable|numeric|between:-180,180',
            'contact_person_name' => 'nullable|string|max:191',
            'contact_person_number' => PhoneNumber::rules('nullable'),
            'address_type' => 'nullable|string|max:50',
            'road' => 'nullable|string|max:191',
            'house' => 'nullable|string|max:191',
            'floor' => 'nullable|string|max:191',
            'area_id' => 'nullable|integer',
            'zip_code_id' => 'nullable|integer',
            'delivery_instruction' => 'nullable|string|max:1000',
        ];
    }

    public function messages(): array
    {
        return [
            'order_type.in' => translate('messages.Request type must be home delivery or take away'),
            'images.max' => translate('messages.You can add at most 5 prescription images'),
            'address.required_if' => translate('messages.Delivery address is required for home delivery'),
            'latitude.required_if' => translate('messages.Delivery address location is required for home delivery'),
            'longitude.required_if' => translate('messages.Delivery address location is required for home delivery'),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $total = count($this->uploadedImages()) + count($this->savedImages());

            if ($total < 1) {
                $validator->errors()->add('images', translate('messages.Add at least one prescription image'));
            }

            if ($total > PrescriptionRequestService::MAX_IMAGES) {
                $validator->errors()->add('images', translate('messages.You can add at most 5 prescription images'));
            }

            foreach ($this->savedImages() as $fileName) {
                if (! app(PrescriptionRequestService::class)->savedImageExists((int) $this->user()?->id, $fileName)) {
                    $validator->errors()->add('saved_images', translate('messages.A saved prescription image was not found, choose it again'));

                    return;
                }
            }
        });
    }

    public function payload(): array
    {
        $isDelivery = $this->input('order_type') === 'delivery';

        return [
            'order_type' => $this->input('order_type'),
            'images' => $this->uploadedImages(),
            'saved_images' => $this->savedImages(),
            'instructions' => $this->input('instructions'),
            'address' => $isDelivery ? [
                'address' => $this->input('address'),
                'contact_person_name' => $this->input('contact_person_name'),
                'contact_person_number' => $this->input('contact_person_number'),
                'address_type' => $this->input('address_type'),
                'road' => $this->input('road'),
                'house' => $this->input('house'),
                'floor' => $this->input('floor'),
                'area_id' => $this->input('area_id'),
                'zip_code_id' => $this->input('zip_code_id'),
                'delivery_instruction' => $this->input('delivery_instruction'),
            ] : null,
            'latitude' => $isDelivery ? $this->input('latitude') : null,
            'longitude' => $isDelivery ? $this->input('longitude') : null,
        ];
    }

    private function uploadedImages(): array
    {
        return array_values(array_filter(Arr::wrap($this->file('images'))));
    }

    private function savedImages(): array
    {
        $saved = $this->input('saved_images', []);
        $saved = is_string($saved) ? (json_decode($saved, true) ?? []) : $saved;

        return array_values(array_filter((array) $saved, 'is_string'));
    }
}
