<?php

declare(strict_types=1);

use App\Scheduling\Day;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $days = $this->daysFromSettings();

        Schema::create('closed_days', function (Blueprint $table): void {
            $table->id();
            $table->date('day')->unique();
            $table->string('name')->nullable();
        });

        Schema::create('closed_day_changes', function (Blueprint $table): void {
            $table->id();
            // Empty for the days that come from the settings file below.
            $table->foreignId('person_id')->nullable()->constrained('people');
            $table->string('action');
            $table->jsonb('days');
            $table->string('name')->nullable();
            $table->timestampTz('created_at');
        });

        DB::unprepared('CREATE TRIGGER closed_day_changes_are_append_only BEFORE UPDATE OR DELETE ON closed_day_changes
            FOR EACH ROW EXECUTE FUNCTION refuse_history_change()');

        if ($days !== []) {
            DB::table('closed_days')->insert(array_map(fn (string $day) => ['day' => $day], $days));
            DB::table('closed_day_changes')->insert(['action' => 'closed', 'days' => json_encode($days), 'created_at' => now()]);
        }
    }

    public function down(): void
    {
        foreach (['closed_day_changes', 'closed_days'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    /**
     * In v0.1 closed days were in WORKSHOP_HOLIDAYS. A migration runs once, so a day that is opened later does not come back.
     *
     * @return list<string>
     */
    private function daysFromSettings(): array
    {
        /** @var list<string> $values */
        $values = config()->array('workshop.holidays');
        $wrong = array_filter($values, function (string $value): bool {
            try {
                Day::of($value);

                return false;
            } catch (InvalidArgumentException) {
                return true;
            }
        });

        if ($wrong !== []) {
            throw new RuntimeException(
                'Wrong day in WORKSHOP_HOLIDAYS in the .env file: "'.implode('", "', $wrong).'". '
                .'Write each day as YYYY-MM-DD, with commas between them: 2026-12-25,2027-01-01. '
                .'Correct it and start again. Nothing was changed.',
            );
        }

        $days = array_values(array_unique($values));
        sort($days);

        return $days;
    }
};
