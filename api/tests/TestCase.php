<?php

declare(strict_types=1);

namespace Tests;

use App\Orders\OrderChanged;
use App\Workshop\CalendarChanged;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Monday. The example in docs/domain.md starts on this day.
        $this->travelTo('2026-03-02 10:00:00');
        Storage::fake();
        // Tests must not call Reverb.
        Event::fake([OrderChanged::class, CalendarChanged::class]);
    }
}
