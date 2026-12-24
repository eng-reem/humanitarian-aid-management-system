<?php

namespace App\Modules\Beneficiaries\Enums;

enum EnrolmentStatus: string
{
    case PendingVerification = 'pending_verification';
    case Verified = 'verified';
    case NotVerified = 'not_verified';
    case Eligible = 'eligible';
    case Ineligible = 'ineligible';
}
