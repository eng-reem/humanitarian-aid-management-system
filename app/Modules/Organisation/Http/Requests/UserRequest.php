<?php

namespace App\Modules\Organisation\Http\Requests;

use App\Modules\Organisation\Actions\ManageUser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UserRequest extends FormRequest
{
    public function authorize(): bool
    {
        $target = $this->route('user');
        abort_if($target && ! $this->user()->canSeeOffice($target->office_id), 404);

        return $this->user()->allows('core.users.manage');
    }

    public function rules(): array
    {
        $target = $this->route('user');
        $req = $target ? 'sometimes' : 'required';

        return [
            'name' => [$req, 'string', 'min:2', 'max:100'],
            'email' => [$req, 'email', 'max:150', Rule::unique('users', 'email')->ignore($target?->id)],
            'office_id' => [$req, 'integer', Rule::in($this->user()->visibleOfficeIds())],
            'role' => [$req, Rule::in(array_keys(ManageUser::ROLE_OFFICE))],
            'locale' => ['nullable', Rule::in(['ar', 'en'])],
            'is_active' => ['sometimes', 'boolean'],
            // Initial or reset password, set by the administrator; the user changes it in their settings.
            'password' => [$target ? 'nullable' : 'required', 'string', Password::min(10)->letters()->numbers()],
        ];
    }
}
