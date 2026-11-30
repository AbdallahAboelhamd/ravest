<?php

namespace Modules\Admin\Enums;

enum DailyStatsScope: string
{
    case Platform = 'platform';
    case Laundry = 'laundry';
    case Zone = 'zone';
}
