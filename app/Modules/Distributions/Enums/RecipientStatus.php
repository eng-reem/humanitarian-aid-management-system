<?php

namespace App\Modules\Distributions\Enums;

enum RecipientStatus: string
{
    case Listed = 'listed';
    case Received = 'received';
    case Absent = 'absent';
}
