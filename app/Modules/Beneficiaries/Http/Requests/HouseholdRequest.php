<?php

namespace App\Modules\Beneficiaries\Http\Requests;

use App\Modules\Core\Support\BlindIndex;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HouseholdRequest extends FormRequest
{
    public function authorize(): bool
    {
        $household = $this->route('household');
        if ($household) {
            abort_unless($this->user()->canSeeOffice($household->office_id), 404);

            return $this->user()->can('update', $household);
        }

        return $this->user()->can('create', \App\Modules\Beneficiaries\Models\Household::class);
    }

    /** Store phone and ID in one canonical form, whatever the user typed. */
    protected function prepareForValidation(): void
    {
        if ($this->filled('phone')) {
            $this->merge(['phone' => '+'.BlindIndex::normalisePhone($this->input('phone'))]);
        }
        if ($this->filled('national_id')) {
            $this->merge(['national_id' => BlindIndex::normaliseId($this->input('national_id'))]);
        }
    }

    public function rules(): array
    {
        $governorates = config('aid.governorates');
        $existing = $this->route('household');
        $localities = $governorates[$this->input('governorate', $existing?->governorate)] ?? [];
        $currentLocalities = $governorates[$this->input('current_governorate', $existing?->current_governorate)] ?? [];
        $inaccessible = config('aid.inaccessible_governorates', []);

        $creating = $this->isMethod('post');
        $req = $creating ? 'required' : 'sometimes';

        return [
            'office_id' => [$req, 'integer', Rule::in($this->user()->visibleOfficeIds())],
            'head_name' => [$req, 'string', 'min:2', 'max:100'],
            'head_gender' => [$req, Rule::in(['f', 'm'])],
            'head_birth_year' => [$req, 'integer', 'min:'.(now()->year - 110), 'max:'.(now()->year - 14)],
            'phone' => ['nullable', 'string', function ($attr, $value, $fail) {
                if (! BlindIndex::isValidMobile(ltrim($value, '+'))) {
                    $fail(__('errors.phone_format'));
                }
            }],
            'national_id' => ['nullable', 'digits:9'],
            'governorate' => [$req, Rule::in(array_keys($governorates))],
            'district' => [$req, Rule::in($localities)],
            'address' => ['nullable', 'string', 'max:255'],
            // Displacement: where the household lives now (drives targeting and the serving office).
            'displacement_status' => [$req, Rule::in(['resident', 'displaced'])],
            'current_governorate' => ['nullable', 'required_if:displacement_status,displaced', Rule::in(array_keys($governorates)),
                function ($attr, $value, $fail) use ($inaccessible) {
                    if ($this->input('displacement_status') === 'displaced' && in_array($value, $inaccessible, true)) {
                        $fail(__('errors.current_location_inaccessible'));
                    }
                }],
            'current_locality' => ['nullable', 'required_if:displacement_status,displaced', Rule::in($currentLocalities)],
            'shelter_type' => ['nullable', 'required_if:displacement_status,displaced', Rule::in(config('aid.shelter_types'))],
            'shelter_name' => ['nullable', 'string', 'max:150'],
            'displaced_since' => ['nullable', 'date', 'before_or_equal:today'],
            // Either a member list (everyone except the head) or, without one, the counts.
            'members' => ['nullable', 'array', 'max:29'],
            'members.*.full_name' => ['required', 'string', 'min:2', 'max:100'],
            'members.*.sex' => ['required', Rule::in(['f', 'm'])],
            'members.*.birth_year' => ['required', 'integer', 'min:'.(now()->year - 110), 'max:'.now()->year],
            'members.*.relationship' => ['required', Rule::in(config('aid.relationships'))],
            'members.*.disability' => ['nullable', 'boolean'],
            'members.*.chronic_illness' => ['nullable', 'boolean'],
            'members.*.pregnant_or_lactating' => ['nullable', 'boolean'],
            'size' => [$creating ? 'required_without:members' : 'sometimes', 'integer', 'min:1', 'max:30'],
            'females' => ['nullable', 'integer', 'min:0', 'lte:size'],
            'males' => ['nullable', 'integer', 'min:0', 'lte:size'],
            'children_under_5' => ['nullable', 'integer', 'min:0', 'lte:size'],
            'elderly' => ['nullable', 'integer', 'min:0', 'lte:size'],
            'disabled_members' => ['nullable', 'integer', 'min:0', 'lte:size'],
            'sms_opt_out' => ['nullable', 'boolean'],
            'consent' => [$creating ? 'accepted' : 'nullable'],
            'confirm_not_duplicate' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            $size = (int) $this->input('size');
            if ($this->filled(['females', 'males']) && ((int) $this->input('females') + (int) $this->input('males')) !== $size) {
                $v->errors()->add('size', __('errors.size_mismatch'));
            }
            // Not displaced means living at the origin, which must itself be habitable.
            $status = $this->input('displacement_status', $this->route('household')?->displacement_status);
            $origin = $this->input('governorate', $this->route('household')?->governorate);
            if ($status === 'resident' && in_array($origin, config('aid.inaccessible_governorates', []), true)) {
                $v->errors()->add('displacement_status', __('errors.current_location_inaccessible'));
            }
        });
    }
}
