<?php

declare(strict_types=1);

namespace App\Workshop;

use App\Access\Person;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Without this, a browser that entered the demo as a manager would stay a manager after the demo is turned off.
 */
final class EndDemo extends Command
{
    protected $signature = 'demo:end';

    protected $description = 'Sign out all demo people. Runs at every start without demo mode.';

    public function handle(): int
    {
        $people = Person::query()->whereLike('email', '%@demo.test')->pluck('id');
        DB::table('sessions')->whereIn('user_id', $people)->delete();

        return self::SUCCESS;
    }
}
