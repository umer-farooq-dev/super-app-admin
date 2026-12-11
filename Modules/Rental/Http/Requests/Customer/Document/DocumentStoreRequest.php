<?php

namespace Modules\Rental\Http\Requests\Customer\Document;

use App\Http\Requests\BaseRequest;
use Modules\Rental\Entities\RentalCustomerDocument;
use Modules\Rental\Services\Trip\RentalCustomerDocumentService;

/**
 * A driving licence or identity document for self-driven trips: number, expiry date and 1–4 files
 * (jpg, jpeg, png, pdf; 2 MB each). On an update, `keep_images` names the current files to keep;
 * `images[]` adds new ones.
 */
class DocumentStoreRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'type' => 'required|in:'.implode(',', RentalCustomerDocumentService::TYPES),
            'number' => 'required|string|max:100',
            'expiry_date' => 'required|date|after:today',
            'images' => 'nullable|array|max:'.RentalCustomerDocument::MAX_FILES,
            'images.*' => 'file|mimes:'.RentalCustomerDocumentService::FILE_EXTENSIONS.'|max:'.(RentalCustomerDocumentService::MAX_FILE_MB * 1024),
            'keep_images' => 'nullable|array',
            'keep_images.*' => 'string|max:191',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $total = count($this->keptFiles()) + count($this->uploads());
            if ($total < 1 || $total > RentalCustomerDocument::MAX_FILES) {
                $validator->errors()->add('images', translate('messages.Upload 1 to 4 files for the document'));
            }
        });
    }

    public function payload(): array
    {
        return $this->only(['type', 'number', 'expiry_date']);
    }

    /** Current files the customer keeps (unknown names are ignored). */
    public function keptFiles(): array
    {
        $current = app(RentalCustomerDocumentService::class)->currentFileNames((int) $this->user()?->id, (string) $this->input('type'));

        return array_values(array_intersect($current, (array) $this->input('keep_images', [])));
    }

    /** @return list<\Illuminate\Http\UploadedFile> */
    public function uploads(): array
    {
        return array_values(array_filter((array) $this->file('images', [])));
    }
}
