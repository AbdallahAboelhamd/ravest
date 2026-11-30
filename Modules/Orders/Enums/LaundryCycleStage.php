<?php

namespace Modules\Orders\Enums;

enum LaundryCycleStage: string
{
    case Received = 'received';
    case Inspecting = 'inspecting';
    case Washing = 'washing';
    case Ironing = 'ironing';
    case Packing = 'packing';
    case Ready = 'ready';
}
