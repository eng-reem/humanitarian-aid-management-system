<?php

namespace App\Modules\Distributions\Enums;

enum Modality: string
{
    case FoodParcel = 'food_parcel';
    case HygieneKit = 'hygiene_kit';
    case Cash = 'cash';

    public function isInKind(): bool
    {
        return $this !== self::Cash;
    }
}
