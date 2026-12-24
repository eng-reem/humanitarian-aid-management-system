<?php

namespace App\Modules\Beneficiaries\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * Masking by default (doc 07 §5.1): without beneficiaries.pii.view the name is
 * shown as initials; phone and ID are always masked here and only revealed
 * through the logged reveal endpoint.
 */
class HouseholdResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $pii = $request->user()?->can('beneficiaries.pii.view');

        return [
            'id' => $this->ulid,
            'reference' => $this->reference,
            'head_name' => $pii ? $this->head_name : self::initials($this->head_name),
            'head_gender' => $this->head_gender,
            'head_age' => now()->year - $this->head_birth_year,
            'phone_masked' => self::mask($this->phone),
            'national_id_masked' => self::mask($this->national_id),
            'governorate' => $this->governorate,
            'governorate_label' => __('governorate.'.$this->governorate),
            'district' => $this->district,
            'district_label' => __('locality.'.$this->district),
            'address' => $pii ? $this->address : null,
            'sms_opt_out' => (bool) $this->sms_opt_out,
            'displacement_status' => $this->displacement_status,
            'displacement_label' => __('displacement.'.$this->displacement_status),
            'current_governorate' => $this->current_governorate,
            'current_governorate_label' => $this->current_governorate ? __('governorate.'.$this->current_governorate) : null,
            'current_locality' => $this->current_locality,
            'current_locality_label' => $this->current_locality ? __('locality.'.$this->current_locality) : null,
            'shelter_type' => $this->shelter_type,
            'shelter_label' => $this->shelter_type ? __('shelter.'.$this->shelter_type) : null,
            'shelter_name' => $this->shelter_name,
            'displaced_since' => $this->displaced_since?->toDateString(),
            'size' => $this->size,
            'females' => $this->females,
            'males' => $this->males,
            'children_under_5' => $this->children_under_5,
            'elderly' => $this->elderly,
            'disabled_members' => $this->disabled_members,
            'members_recorded' => (bool) $this->members_recorded,
            'members' => $this->whenLoaded('members', fn () => self::members($this->resource, $request->user())),
            'vulnerability_score' => $this->vulnerability_score,
            'status' => $this->status,
            'anonymised_at' => $this->anonymised_at?->toIso8601String(),
            'anonymised_reason' => $this->anonymised_reason,
            'duplicate_of' => $this->duplicate_of_id ? \App\Modules\Beneficiaries\Models\Household::whereKey($this->duplicate_of_id)->value('ulid') : null,
            'office' => $this->whenLoaded('office', fn () => ['id' => $this->office->id, 'name' => $this->office->name]),
            'consent_given_at' => $this->consent_given_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /** Members with the same masking as the head: initials without beneficiaries.pii.view. */
    public static function members(\App\Modules\Beneficiaries\Models\Household $household, ?\App\Models\User $user): array
    {
        $pii = $user?->can('beneficiaries.pii.view');

        return $household->members->map(fn ($m) => [
            'id' => $m->ulid,
            'is_head' => $m->is_head,
            'name' => $pii ? $m->full_name : self::initials($m->full_name),
            'sex' => $m->sex,
            'birth_year' => $m->birth_year,
            'age' => $m->age(),
            'relationship' => $m->relationship,
            'relationship_label' => __('relationship.'.$m->relationship),
            'disability' => $m->disability,
            'chronic_illness' => $m->chronic_illness,
            'pregnant_or_lactating' => $m->pregnant_or_lactating,
            'left_at' => $m->left_at?->toDateString(),
            'left_reason' => $m->left_reason,
            'left_reason_label' => $m->left_reason ? __('member_left.'.$m->left_reason) : null,
        ])->values()->all();
    }

    public static function initials(string $name): string
    {
        return collect(preg_split('/\s+/u', trim($name)))->filter()->take(3)
            ->map(fn ($part) => Str::substr($part, 0, 1).'.')->implode(' ');
    }

    public static function mask(?string $value): ?string
    {
        if (! $value) {
            return null;
        }
        $len = mb_strlen($value);

        return str_repeat('•', max($len - 3, 0)).mb_substr($value, -3);
    }
}
