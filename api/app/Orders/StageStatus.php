<?php

declare(strict_types=1);

namespace App\Orders;

enum StageStatus: string
{
    case ToDo = 'todo';
    case InProgress = 'in_progress';
    case Done = 'done';
}
