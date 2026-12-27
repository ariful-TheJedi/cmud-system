<?php

namespace App\Modules\Academy\Certificate\Enums;

enum CertificateReissueStatus: string
{
    case Requested = 'requested';
    case UnderReview = 'under_review';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Processing = 'processing';
    case Issued = 'issued';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';
}
