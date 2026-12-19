<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Colunas de procedência obrigatórias para qualquer dado de transporte. */
    private function provenance(Blueprint $table): void
    {
        $table->string('source', 60)->default('manual');       // manual, gtfs, semob-df, antt, operadora, demo
        $table->string('source_reference')->nullable();         // id/arquivo na fonte
        $table->timestamp('source_updated_at')->nullable();
        $table->string('validation_status', 20)->default('pending'); // pending, validated, rejected
        $table->boolean('is_demo')->default(false);
    }

    public function up(): void
    {
        Schema::create('terminals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('municipality_id')->constrained()->restrictOnDelete();
            $table->foreignId('administrative_region_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->string('address')->nullable();
            $table->boolean('is_accessible')->nullable();
            $this->provenance($table);
            $table->timestamps();
        });

        Schema::create('bus_stops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('municipality_id')->constrained()->restrictOnDelete();
            $table->string('code', 40)->nullable();
            $table->string('name');
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->boolean('has_shelter')->nullable();
            $table->boolean('is_accessible')->nullable();
            $this->provenance($table);
            $table->timestamps();
            $table->index(['lat', 'lng']);
        });

        Schema::create('transit_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('municipality_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code', 30);                 // número da linha
            $table->string('name');
            $table->string('service_type', 30)->default('urban'); // urban, metropolitan, interstate, express, rural
            $table->string('color', 7)->nullable();
            $table->text('fare_info')->nullable();       // texto livre conforme fonte
            $table->text('accessibility_info')->nullable();
            $table->text('notice')->nullable();          // aviso operacional
            $table->boolean('is_active')->default(true);
            $this->provenance($table);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['code', 'company_id', 'is_demo']);
            $table->index('code');
        });

        // Variante = sentido/itinerário de uma linha
        Schema::create('line_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transit_line_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('direction');   // 0 = ida, 1 = volta (padrão GTFS)
            $table->string('origin');
            $table->string('destination');
            $table->string('headsign')->nullable();
            $table->foreignId('origin_terminal_id')->nullable()->constrained('terminals')->nullOnDelete();
            $table->foreignId('destination_terminal_id')->nullable()->constrained('terminals')->nullOnDelete();
            $table->longText('route_geojson')->nullable(); // LineString do itinerário (line_routes simplificado)
            $table->text('itinerary_text')->nullable();
            $table->timestamps();
            $table->unique(['transit_line_id', 'direction', 'headsign']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('line_variants');
        Schema::dropIfExists('transit_lines');
        Schema::dropIfExists('bus_stops');
        Schema::dropIfExists('terminals');
    }
};
