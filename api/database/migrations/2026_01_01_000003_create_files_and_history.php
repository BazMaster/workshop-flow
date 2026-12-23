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
        Schema::create('files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->timestampsTz();
        });

        Schema::create('file_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('file_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('original_name');
            $table->string('path')->unique();
            $table->unsignedBigInteger('size');
            $table->foreignId('uploaded_by')->constrained('people');
            $table->timestampTz('created_at');
            $table->unique(['file_id', 'number']);
        });

        Schema::create('history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained();
            $table->foreignId('person_id')->constrained('people');
            $table->string('action');
            // The name as it was then: the stage may be renamed or removed later.
            $table->string('stage')->nullable();
            $table->string('reason', 500)->nullable();
            $table->jsonb('changes');
            $table->date('forecast_before')->nullable();
            $table->date('forecast_after')->nullable();
            $table->unsignedInteger('order_version');
            $table->timestampTz('created_at');
            $table->unique(['order_id', 'order_version']);
        });

        // History is only added to. The database refuses the rest, whatever the code does.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION refuse_history_change() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'History cannot be changed or deleted';
            END
            $$;
            CREATE TRIGGER history_is_append_only BEFORE UPDATE OR DELETE ON history
                FOR EACH ROW EXECUTE FUNCTION refuse_history_change();
            SQL);
    }

    public function down(): void
    {
        foreach (['history', 'file_versions', 'files'] as $table) {
            Schema::dropIfExists($table);
        }

        DB::unprepared('DROP FUNCTION IF EXISTS refuse_history_change()');
    }
};
