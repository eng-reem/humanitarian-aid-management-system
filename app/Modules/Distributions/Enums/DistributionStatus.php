<?php

namespace App\Modules\Distributions\Enums;

enum DistributionStatus: string
{
    case Draft = 'draft';
    case Planned = 'planned';
    case InProgress = 'in_progress';
    case Closed = 'closed';
    case Cancelled = 'cancelled';
}
