<?php

namespace App\Modules\Programmes\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Donor fields (FR-PRG-1). Fictional organisations only in the demo. */
class DonorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->allows('projects.donors.manage', 'projects:write');
    }

    public function rules(): array
    {
        $req = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'name' => [$req, 'string', 'max:150', Rule::unique('donors')->ignore($this->route('donor')?->id)],
            'type' => [$req, Rule::in(config('aid.donor_types'))],
            'country' => ['nullable', 'string', 'max:80'],
            'is_active' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
