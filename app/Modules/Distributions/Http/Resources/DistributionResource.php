<?php

namespace App\Modules\Distributions\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DistributionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'code' => $this->code,
            'title' => $this->title,
            'modality' => $this->modality->value,
            'modality_label' => __('modality.'.$this->modality->value),
            'status' => $this->status->value,
            'status_label' => __('dstatus.'.$this->status->value),
            'planned_date' => $this->planned_date->toDateString(),
            'location' => $this->location,
            'target_governorate' => $this->target_governorate,
            'target_localities' => $this->target_localities,
            'target_area' => $this->targetAreaLabel(),
            'items_per_household' => $this->items_per_household,
            'cash' => $this->cash_amount !== null ? ['amount' => (string) $this->cash_amount, 'currency' => $this->currency] : null,
            'codes_expire_at' => $this->codes_expire_at?->toDateString(),
            'project' => $this->whenLoaded('project', fn () => ['id' => $this->project->ulid, 'code' => $this->project->code, 'name' => $this->project->name]),
            'stats' => $this->when(isset($this->recipients_count), fn () => [
                'recipients' => (int) $this->recipients_count,
                'received' => (int) $this->received_count,
                'absent' => (int) $this->absent_count,
            ]),
            'started_at' => $this->started_at?->toIso8601String(),
            'closed_at' => $this->closed_at?->toIso8601String(),
        ];
    }
}
