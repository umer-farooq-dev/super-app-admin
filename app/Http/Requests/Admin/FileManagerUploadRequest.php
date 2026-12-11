<?php

namespace App\Http\Requests\Admin;

use App\Rules\ImageFile;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** Uploading images, or a zip to extract, into the file manager. */
class FileManagerUploadRequest extends FormRequest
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
            'images.*' => ImageFile::rules('required_without:file'),
            'file' => 'required_without:images|mimetypes:application/zip',
            'path' => 'required_if:disk,local',
        ];
    }
}
