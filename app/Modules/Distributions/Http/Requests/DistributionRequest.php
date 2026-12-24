<?php

namespace App\Modules\Distributions\Http\Requests;

use App\Modules\Distributions\Enums\Modality;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DistributionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->allows('distributions.manage', 'distributions:write');
    }

    public function rules(): array
    {
        $req = $this->isMethod('post') ? 'required' : 'sometimes';
        $cash = $this->input('modality') === Modality::Cash->value;

        return [
            'title' => [$req, 'string', 'max:200'],
            'modality' => [$req, Rule::enum(Modality::class)],
            'planned_date' => [$req, 'date'],
            'location' => [$req, 'string', 'max:200'],
            'items_per_household' => [$cash ? 'nullable' : 'required_with:modality', 'nullable', 'integer', 'min:1', 'max:50'],
            'cash_amount' => [$cash ? 'required' : 'nullable', 'numeric', 'min:1', 'max:100000'],
            'codes_expire_at' => ['nullable', 'date', 'after_or_equal:planned_date'],
            'target_governorate' => ['nullable', Rule::in(\App\Modules\Beneficiaries\Models\Household::accessibleGovernorates())],
            'target_localities' => ['nullable', 'array', 'prohibited_if:target_governorate,null'],
            'target_localities.*' => [Rule::in(config('aid.governorates.'.$this->input('target_governorate'), []))],
        ];
    }
}
