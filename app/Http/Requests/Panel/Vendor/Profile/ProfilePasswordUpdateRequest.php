<?php

namespace App\Http\Requests\Panel\Vendor\Profile;

use App\Rules\StrongPassword;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Panel request — plain FormRequest, so a failed validation redirects back with the error bag
 * rather than emitting the API envelope. See
 * Documentation/architecture/panel-refactor-implementation.md §5 D2.
 */
class ProfilePasswordUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * `same:confirm_password` rather than `confirmed`, because the form's second field is named
     * `confirm_password` and not `password_confirmation`.
     *
     * `current_password` is scoped to the actor's own guard: account() is always the signed-in
     * account, never an owner looked up from an employee's session, so this compares the row whose
     * password is about to change and an employee still cannot touch the owner's (decision #26).
     * Without it, a live session could set a new password with no knowledge of the old one.
     *
     * @return array<string, ValidationRule|array|string>
     */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'current_password:'.$this->guard()],
            'password' => StrongPassword::rules('required', ['same:confirm_password', 'different:current_password']),
            'confirm_password' => 'required',
        ];
    }

    public function messages(): array
    {
        return [
            'current_password.current_password' => translate('messages.The current password is incorrect'),
            'password.different' => translate('messages.The new password must differ from the current one'),
        ];
    }

    private function guard(): string
    {
        return $this->isOwner() ? 'vendor' : 'vendor_employee';
    }

    public function isOwner(): bool
    {
        return auth('vendor')->check();
    }

    public function account(): mixed
    {
        return $this->isOwner() ? auth('vendor')->user() : auth('vendor_employee')->user();
    }
}
