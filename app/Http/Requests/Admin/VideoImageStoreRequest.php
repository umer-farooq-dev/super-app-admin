<?php

namespace App\Http\Requests\Admin;

use App\Rules\VideoFile;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The video section's banner: a hosted video URL or an uploaded image, plus an optional video file.
 *
 * `banner_video` is required only when `banner_type` is `video`; the uploaded file itself is
 * `nullable`, so a section can carry a URL, a file, or neither.
 */
class VideoImageStoreRequest extends FormRequest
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
            'section_title' => 'required',
            'banner_type' => 'required',
            'banner_video' => 'required_if:banner_type,video',
            'banner_video_content' => VideoFile::rules('nullable', 5120),
        ];
    }
}
