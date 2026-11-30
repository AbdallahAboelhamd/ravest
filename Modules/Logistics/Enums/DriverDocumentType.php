<?php

namespace Modules\Logistics\Enums;

enum DriverDocumentType: string
{
    case NationalId = 'national_id';
    case License = 'license';
    case VehicleRegistration = 'vehicle_registration';
    case Insurance = 'insurance';
}
