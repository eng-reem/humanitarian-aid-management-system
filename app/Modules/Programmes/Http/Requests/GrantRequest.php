<?php

namespace App\Modules\Programmes\Http\Requests;

use App\Modules\Programmes\Models\Grant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Grant fields (FR-PRG-2), the same for the web and the API. */
class GrantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->allows('projects.grants.manage', 'projects:write');
    }

    protected function prepareForValidation(): void
    {
        foreach (['donor_id' => \App\Modules\Programmes\Models\Donor::class] as $key => $model) {
            // Accept the public id (ULID) from the API and the forms.
            if (is_string($this->input($key)) && ! ctype_digit($this->input($key))) {
                $this->merge([$key => $model::where('ulid', $this->input($key))->value('id') ?? 0]);
            }
        }
    }

    public function rules(): array
    {
        $creating = $this->isMethod('post');
        $req = $creating ? 'required' : 'sometimes';
        /** @var Grant|null $grant */
        $grant = $this->route('grant');

        return [
            'donor_id' => [$req, 'integer', Rule::exists('donors', 'id')->where('is_active', true)],
            'office_id' => [$req, 'integer', Rule::in($this->user()->visibleOfficeIds())],
            'donor_reference' => [$req, 'string', 'max:60',
                Rule::unique('grants')->where('donor_id', $this->input('donor_id', $grant?->donor_id))->ignore($grant?->id)],
            'title' => [$req, 'string', 'max:200'],
            'amount' => [$req, 'numeric', 'min:1', 'max:999999999999'],
            'currency' => [$req, Rule::in(config('aid.grant_currencies'))],
            'exchange_rate' => ['nullable', 'numeric', 'gt:0', 'max:100000',
                Rule::requiredIf(fn () => $this->input('currency', $grant?->currency) !== config('aid.currency') && ! $grant)],
            'start_date' => [$req, 'date'],
            'end_date' => [$req, 'date', 'after:start_date'],
            'status' => [$req, Rule::in(['pipeline', 'active', 'closed'])],
            'conditions' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
