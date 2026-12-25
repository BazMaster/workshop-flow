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
        Schema::create('stage_materials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stage_id')->index()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->decimal('quantity', 10, 3)->nullable();
            $table->string('unit')->nullable();
            // The first day on which the material can be used. Empty: nobody knows yet.
            $table->date('expected_on')->nullable();
            $table->date('arrived_on')->nullable();
            $table->foreignId('arrived_by')->nullable()->constrained('people');
            $table->timestampsTz();
        });

        DB::statement('ALTER TABLE stage_materials ADD CONSTRAINT stage_materials_quantity_check CHECK (quantity > 0)');
        DB::statement('ALTER TABLE stage_materials ADD CONSTRAINT stage_materials_arrived_check
            CHECK ((arrived_on IS NULL) = (arrived_by IS NULL))');
    }

    public function down(): void
    {
        Schema::dropIfExists('stage_materials');
    }
};
