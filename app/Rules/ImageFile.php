<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Validator;
use App\Traits\System\ValidationPresenceTrait;

class ImageFile implements ValidationRule
{
    use ValidationPresenceTrait;

    public bool $implicit = true;

    /**
     * $requiredMessage names the field when "Image is required" is too vague — a `required` entry
     * in a form's messages() cannot do it, because this rule is implicit and answers a blank value
     * with its own string rather than through the `required` rule.
     */
    public function __construct(
        private bool $required = false,
        private ?int $maxKilobytes = null,
        private ?string $requiredMessage = null
    ) {}

    public static function rules(mixed $presence = 'nullable', ?int $maxKilobytes = null, ?string $requiredMessage = null): array
    {
        if ($presence === 'required' || $presence === 'nullable') {
            return [new self($presence === 'required', $maxKilobytes, $requiredMessage)];
        }

        return [...self::presenceRules($presence), new self(false, $maxKilobytes, $requiredMessage)];
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (blank($value)) {
            if ($this->required) {
                $fail($this->requiredMessage ?? translate('messages.Image is required'));
            }

            return;
        }

        $max = $this->maxKilobytes ?? MAX_FILE_SIZE * 1024;

        $validator = Validator::make(
            [$attribute => $value],
            [$attribute => ['image', 'mimes:'.IMAGE_FORMAT_FOR_VALIDATION, 'max:'.$max]],
            [
                $attribute.'.image' => translate('messages.Image must be a valid image file'),
                $attribute.'.mimes' => translate('messages.Image must be in format').': '.IMAGE_FORMAT,
                $attribute.'.max' => translate('messages.Image must be less than').' '.round($max / 1024, 2).'mb',
            ]
        );

        foreach ($validator->errors()->get($attribute) as $message) {
            $fail($message);
        }
    }
}
