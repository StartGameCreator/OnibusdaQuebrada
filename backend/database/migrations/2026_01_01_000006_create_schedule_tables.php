<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Equivalente ao calendar.txt do GTFS
        Schema::create('service_calendars', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();      // ex.: DU, SAB, DOM, FER
            $table->string('name', 80);
            foreach (['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'] as $day) {
                $table->boolean($day)->default(false);
            }
            $table->boolean('holidays')->default(false);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->timestamps();
        });

        Schema::create('schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('line_variant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_calendar_id')->constrained()->restrictOnDelete();
            $table->foreignId('terminal_id')->nullable()->constrained()->nullOnDelete();
            $table->time('departure_time');
            $table->string('note')->nullable();
            $table->string('source', 60)->default('manual');
            $table->string('source_reference')->nullable();
            $table->timestamp('source_updated_at')->nullable();
            $table->string('validation_status', 20)->default('pending');
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->unique(['line_variant_id', 'service_calendar_id', 'departure_time'], 'schedules_unique_departure');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schedules');
        Schema::dropIfExists('service_calendars');
    }
};
