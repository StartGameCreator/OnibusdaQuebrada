<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Feriados (nacionais, estaduais/distritais, municipais) — usados nas "próximas partidas"
        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('name', 120);
            $table->string('scope', 20)->default('national'); // national, state, municipal
            $table->foreignId('state_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('municipality_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('source', 120)->nullable();
            $table->timestamps();
            $table->unique(['date', 'scope', 'state_id', 'municipality_id'], 'holidays_unique');
        });

        // Favoritos do passageiro (anônimo por aparelho)
        Schema::create('favorites', function (Blueprint $table) {
            $table->id();
            $table->char('device_hash', 64)->index();
            $table->string('type', 10); // line, stop
            $table->unsignedBigInteger('ref_id');
            $table->foreignId('transit_line_id')->nullable()->constrained()->cascadeOnDelete(); // para ponto: linha preferida
            $table->timestamps();
            $table->unique(['device_hash', 'type', 'ref_id']);
        });

        // Alerta "ônibus chegando no meu ponto": reaproveita passenger_alerts
        Schema::table('passenger_alerts', function (Blueprint $table) {
            $table->foreignId('terminal_id')->nullable()->change();
            $table->foreignId('bus_stop_id')->nullable()->after('terminal_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('minutes_before')->nullable()->after('bus_stop_id');
            $table->unsignedBigInteger('last_notified_vehicle_id')->nullable()->after('last_triggered_at');
        });

        // Código de convite para o profissional pedir vínculo (em vez do id numérico)
        Schema::table('companies', function (Blueprint $table) {
            $table->string('invite_code', 12)->nullable()->unique()->after('cnpj');
        });

        // Rádio web (AzuraCast ou qualquer stream compatível)
        Schema::create('radio_stations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('stream_url', 500);
            $table->string('nowplaying_api_url', 500)->nullable(); // ex.: https://radio.exemplo/api/nowplaying/estacao
            $table->string('logo_url', 500)->nullable();
            $table->string('description', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('radio_programs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('radio_station_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('host', 120)->nullable();
            $table->unsignedTinyInteger('weekday'); // 0 = domingo … 6 = sábado
            $table->time('starts_at');
            $table->time('ends_at');
            $table->string('description', 500)->nullable();
            $table->timestamps();
            $table->index(['radio_station_id', 'weekday']);
        });

        // Histórico de importações de dados oficiais (GTFS)
        Schema::create('import_runs', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20)->default('gtfs');
            $table->string('source', 120); // ex.: SEMOB-DF
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->string('file_path', 500);
            $table->string('status', 20)->default('queued'); // queued, running, done, failed
            $table->json('stats')->nullable();
            $table->json('warnings')->nullable();
            $table->text('error')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_runs');
        Schema::dropIfExists('radio_programs');
        Schema::dropIfExists('radio_stations');
        Schema::table('companies', fn (Blueprint $t) => $t->dropColumn('invite_code'));
        Schema::table('passenger_alerts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('bus_stop_id');
            $table->dropColumn(['minutes_before', 'last_notified_vehicle_id']);
        });
        Schema::dropIfExists('favorites');
        Schema::dropIfExists('holidays');
    }
};
