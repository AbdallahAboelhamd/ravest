<?php

namespace Modules\Logistics\Enums;

enum DriverJobOfferStatus: string
{
    case Sent = 'sent';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Expired = 'expired';
}
