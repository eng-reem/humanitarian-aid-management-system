<?php

namespace App\Modules\Beneficiaries\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EnrolmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'status' => $this->status->value,
            'status_label' => __('enrolment.'.$this->status->value),
            'project' => $this->whenLoaded('project', fn () => ['id' => $this->project->ulid, 'code' => $this->project->code, 'name' => $this->project->name]),
            'household' => $this->whenLoaded('household', fn () => new HouseholdResource($this->household)),
            'verified_by' => $this->whenLoaded('verifier', fn () => $this->verifier?->name),
            'verified_at' => $this->verified_at?->toIso8601String(),
            'decided_by' => $this->whenLoaded('decider', fn () => $this->decider?->name),
            'decided_at' => $this->decided_at?->toIso8601String(),
            'decision_note' => $this->decision_note,
        ];
    }
}
