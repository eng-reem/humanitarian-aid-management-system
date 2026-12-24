<?php

namespace App\Modules\Distributions\Http\Resources;

use App\Modules\Beneficiaries\Http\Resources\HouseholdResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RecipientResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $pii = $request->user()?->can('beneficiaries.pii.view');

        return [
            'id' => $this->ulid,
            'status' => $this->status->value,
            'status_label' => __('recipient.'.$this->status->value),
            'household' => [
                'id' => $this->household->ulid,
                'reference' => $this->household->reference,
                'head_name' => $pii ? $this->household->head_name : HouseholdResource::initials($this->household->head_name),
                'size' => $this->household->size,
                'current_location' => $this->household->current_locality ? __('locality.'.$this->household->current_locality) : null,
                'displaced' => $this->household->displacement_status === 'displaced',
                'vulnerability_score' => $this->household->vulnerability_score,
            ],
            'quantity' => $this->quantity,
            'amount' => $this->amount !== null ? (string) $this->amount : null,
            'received_at' => $this->received_at?->toIso8601String(),
            'received_by' => $this->whenLoaded('receiver', fn () => $this->receiver?->name),
            'receipt_channel' => $this->receipt_channel,
            'proxy_name' => $this->proxy_name,
        ];
    }
}
