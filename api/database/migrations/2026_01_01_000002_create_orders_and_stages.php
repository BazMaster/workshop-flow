<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->string('customer');
            $table->text('customer_contact')->nullable();
            $table->text('internal_note')->nullable();
            $table->date('start_date');
            $table->date('due_date')->index();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestampsTz();
        });

        Schema::create('stages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('name');
            $table->string('team');
            $table->unsignedSmallInteger('duration_days');
            $table->date('not_before')->nullable();
            $table->date('hold_until')->nullable();
            $table->string('hold_reason', 500)->nullable();
            $table->unsignedSmallInteger('delay_days')->default(0);
            $table->string('delay_reason', 500)->nullable();
            $table->date('started_on')->nullable();
            $table->date('finished_on')->nullable();
            $table->date('baseline_start')->nullable();
            $table->date('baseline_finish')->nullable();
            $table->timestampsTz();
            $table->index(['order_id', 'position']);
        });

        DB::statement('ALTER TABLE stages ADD CONSTRAINT stages_dates_check
            CHECK (finished_on IS NULL OR (started_on IS NOT NULL AND finished_on >= started_on))');
        DB::statement('ALTER TABLE stages ADD CONSTRAINT stages_duration_check CHECK (duration_days >= 1)');

        Schema::create('stage_dependencies', function (Blueprint $table): void {
            $table->foreignId('stage_id')->constrained()->cascadeOnDelete();
            $table->foreignId('depends_on_id')->constrained('stages')->cascadeOnDelete();
            $table->primary(['stage_id', 'depends_on_id']);
        });
    }

    public function down(): void
    {
        foreach (['stage_dependencies', 'stages', 'orders'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
