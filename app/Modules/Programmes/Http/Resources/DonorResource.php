<?php

namespace App\Modules\Programmes\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DonorResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'name' => $this->name,
            'type' => $this->type,
            'type_label' => __('donor.type.'.$this->type),
            'country' => $this->country,
            'is_active' => $this->is_active,
            'notes' => $this->notes,
            'grants_count' => $this->whenCounted('grants'),
        ];
    }
}
