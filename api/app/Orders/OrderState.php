<?php

declare(strict_types=1);

namespace App\Orders;

enum OrderState: string
{
    case Active = 'active';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
}
