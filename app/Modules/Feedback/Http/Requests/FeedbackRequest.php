<?php

namespace App\Modules\Feedback\Http\Requests;

use App\Modules\Core\Support\BlindIndex;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FeedbackRequest extends FormRequest
{
    public const AGE_GROUPS = ['child', 'youth', 'adult', 'older'];

    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    public function authorize(): bool
    {
        return $this->user()->allows('feedback.create', 'feedback:create');
    }

    public function rules(): array
    {
        $feedback = config('aid.feedback');

        return [
            'office_id' => ['nullable', 'integer', Rule::in($this->user()->visibleOfficeIds())],
            'project_id' => ['nullable', 'string', 'max:30'],
            'channel' => ['required', Rule::in($feedback['channels'])],
            'category' => ['required', Rule::in(array_keys($feedback['categories']))],
            'priority' => ['nullable', Rule::in(self::PRIORITIES)],
            'anonymous' => ['nullable', 'boolean'],
            'complainant_name' => ['nullable', 'string', 'max:100'],
            'complainant_phone' => ['nullable', 'string', function ($attr, $value, $fail) {
                if (! BlindIndex::isValidMobile(BlindIndex::normalisePhone($value))) {
                    $fail(__('errors.phone_format'));
                }
            }],
            'complainant_gender' => ['nullable', Rule::in(['f', 'm'])],
            'complainant_age_group' => ['nullable', Rule::in(self::AGE_GROUPS)],
            'governorate' => ['nullable', Rule::in(array_keys(config('aid.governorates')))],
            'household_reference' => ['nullable', 'string', 'max:30'],
            'description' => ['required', 'string', 'min:5', 'max:5000'],
            'concerned_user_id' => ['nullable', 'integer', 'exists:users,id'],
        ];
    }
}
