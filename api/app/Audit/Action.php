<?php

declare(strict_types=1);

namespace App\Audit;

enum Action: string
{
    case OrderCreated = 'order.created';
    case OrderUpdated = 'order.updated';
    case OrderCancelled = 'order.cancelled';
    case OrderRestored = 'order.restored';
    case StageStarted = 'stage.started';
    case StageFinished = 'stage.finished';
    case StageSteppedBack = 'stage.stepped_back';
    case StageDelayed = 'stage.delayed';
    case StageHeld = 'stage.held';
    case StageDatesCorrected = 'stage.dates_corrected';
    case MaterialsAdded = 'materials.added';
    case MaterialChanged = 'materials.changed';
    case MaterialsExpected = 'materials.expected';
    case MaterialsArrived = 'materials.arrived';
    case MaterialsArrivalUndone = 'materials.arrival_undone';
    case MaterialRemoved = 'materials.removed';
    case FileAdded = 'file.added';
    case FileVersionAdded = 'file.version_added';
}
