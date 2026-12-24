<?php

namespace App\Modules\Feedback\Http\Resources;

use App\Modules\Beneficiaries\Http\Resources\HouseholdResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Contact details are always masked here; they are revealed through a logged endpoint. */
class FeedbackCaseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $detail = $this->additional['detail'] ?? false;

        return [
            'id' => $this->ulid,
            'reference' => $this->reference,
            'channel' => $this->channel,
            'channel_label' => __('channel.'.$this->channel),
            'category' => $this->category,
            'category_label' => __('category.'.$this->category),
            'sensitivity' => $this->sensitivity,
            'sensitivity_label' => __('sensitivity.'.$this->sensitivity),
            'priority' => $this->priority,
            'priority_label' => __('priority.'.$this->priority),
            'status' => $this->status->value,
            'status_label' => __('fstatus.'.$this->status->value),
            'anonymous' => $this->anonymous,
            'complainant_name' => $this->complainant_name ? HouseholdResource::initials($this->complainant_name) : null,
            'complainant_phone_masked' => HouseholdResource::mask($this->complainant_phone),
            'complainant_gender' => $this->complainant_gender,
            'complainant_age_group' => $this->complainant_age_group,
            'governorate' => $this->governorate,
            'governorate_label' => $this->governorate ? __('governorate.'.$this->governorate) : null,
            'office' => $this->whenLoaded('office', fn () => $this->office->name),
            'project' => $this->whenLoaded('project', fn () => $this->project ? ['id' => $this->project->ulid, 'code' => $this->project->code, 'name' => $this->project->name] : null),
            'household' => $this->whenLoaded('household', fn () => $this->household ? ['id' => $this->household->ulid, 'reference' => $this->household->reference] : null),
            'assignee' => $this->whenLoaded('assignee', fn () => $this->assignee ? ['id' => $this->assignee->id, 'name' => $this->assignee->name] : null),
            'concerned' => $this->when($detail && $user?->can('feedback.manage'), fn () => $this->concerned?->name),
            'referred_to' => $this->referred_to,
            'description' => $this->when($detail, fn () => $this->description),
            'resolution' => $this->when($detail, fn () => $this->resolution),
            'complainant_informed' => $this->complainant_informed,
            'acknowledge_due_at' => $this->acknowledge_due_at?->toIso8601String(),
            'resolve_due_at' => $this->resolve_due_at?->toIso8601String(),
            'acknowledged_at' => $this->acknowledged_at?->toIso8601String(),
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'closed_at' => $this->closed_at?->toIso8601String(),
            'overdue' => $this->isOverdue(),
            'acknowledgement_late' => $this->isAcknowledgementLate(),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator?->name),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
