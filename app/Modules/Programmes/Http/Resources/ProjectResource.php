<?php

namespace App\Modules\Programmes\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProjectResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'code' => $this->code,
            'name' => $this->name,
            'status' => $this->status->value,
            'status_label' => __('status.'.$this->status->value),
            'sector' => $this->sector->value,
            'sector_label' => __('sector.'.$this->sector->value),
            // Donors come from the grants funding the project; the old free-text name is the fallback.
            'donors' => $this->whenLoaded('allocations', fn () => $this->allocations->pluck('grant.donor.name')->unique()->values()->all()),
            'donor_name' => $this->relationLoaded('allocations') && $this->allocations->isNotEmpty()
                ? $this->allocations->pluck('grant.donor.name')->unique()->join(app()->getLocale() === 'ar' ? '، ' : ', ') : $this->donor_name,
            'office' => $this->whenLoaded('office', fn () => ['id' => $this->office->id, 'name' => $this->office->name]),
            'start_date' => $this->start_date->toDateString(),
            'end_date' => $this->end_date->toDateString(),
            'budget' => ['amount' => (string) $this->budget, 'currency' => $this->currency],
            'description' => $this->description,
            'households_enrolled' => $this->whenCounted('enrolments'),
            'distributions_count' => $this->whenCounted('distributions'),
            'available_transitions' => $this->status->availableTransitions(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
