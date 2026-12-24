<?php

namespace App\Modules\Programmes\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GrantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $allocated = $this->allocations_sum_amount ?? $this->allocated();

        return [
            'id' => $this->ulid,
            'donor' => $this->whenLoaded('donor', fn () => ['id' => $this->donor->ulid, 'name' => $this->donor->name, 'type' => $this->donor->type]),
            'office' => $this->whenLoaded('office', fn () => ['id' => $this->office->id, 'name' => $this->office->name]),
            'donor_reference' => $this->donor_reference,
            'title' => $this->title,
            'amount' => (float) $this->amount,
            'currency' => $this->currency,
            'exchange_rate' => (float) $this->exchange_rate,
            'amount_ils' => $this->toShekels((float) $this->amount),
            'allocated' => (float) $allocated,
            'available' => round((float) $this->amount - (float) $allocated, 2),
            'allocated_share' => (float) $this->amount > 0 ? (int) round((float) $allocated * 100 / (float) $this->amount) : 0,
            'start_date' => $this->start_date->toDateString(),
            'end_date' => $this->end_date->toDateString(),
            'status' => $this->status,
            'status_label' => __('grant.status.'.$this->status),
            'conditions' => $this->conditions,
            'next_report' => $this->whenLoaded('reports', function () {
                $r = $this->reports->whereNull('submitted_at')->sortBy('due_date')->first();

                return $r ? ['title' => $r->title, 'due_date' => $r->due_date->toDateString(), 'state' => $r->state()] : null;
            }),
        ];
    }
}
