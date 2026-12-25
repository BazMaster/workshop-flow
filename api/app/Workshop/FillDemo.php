<?php

declare(strict_types=1);

namespace App\Workshop;

use App\Access\Person;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class FillDemo extends Command
{
    protected $signature = 'demo:fill {--fresh : Delete everything first}';

    protected $description = 'Fill an empty database with invented people and orders. Works only in demo mode.';

    public function handle(Workshop $workshop, ClosedDays $closedDays, DemoOrders $orders): int
    {
        if (! $workshop->isDemo()) {
            $this->error('DEMO_MODE is off. Nothing was changed.');

            return self::FAILURE;
        }

        // Demo sign-in on a database with real people would open their data to everybody.
        if (Person::query()->whereNotLike('email', '%@demo.test')->exists()) {
            $this->error('This database has real people. Turn DEMO_MODE off or use another database.');

            return self::FAILURE;
        }

        if ($this->option('fresh')) {
            // CASCADE: modules have their own tables that belong to the stages.
            DB::statement('TRUNCATE people, orders, stages, stage_dependencies, files, file_versions, history, closed_days, closed_day_changes, sessions RESTART IDENTITY CASCADE');
            Storage::deleteDirectory('files');
            $closedDays->forget();
        } elseif (Person::query()->exists()) {
            $this->info('The demo is already filled.');

            return self::SUCCESS;
        }

        // Nobody is watching yet, and Reverb may not be running.
        config(['broadcasting.default' => 'null']);
        DB::transaction($orders->fill(...));
        $this->info('The demo is ready.');

        return self::SUCCESS;
    }
}
