<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('prefix', 30);               // prefixo pintado no veículo
            $table->string('fleet_number', 30);         // nº de frota
            $table->string('plate', 8)->unique();       // normalizada: só letras/dígitos, maiúsculas
            $table->string('model', 80)->nullable();
            $table->string('manufacturer', 80)->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->boolean('is_accessible')->default(false);
            $table->string('photo_path')->nullable();
            $table->foreignId('default_line_id')->nullable()->constrained('transit_lines')->nullOnDelete();
            // pending_approval (pedido por motorista), active, maintenance, inactive
            $table->string('status', 20)->default('pending_approval');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['company_id', 'fleet_number']);
            $table->unique(['company_id', 'prefix']);
        });

        // Escala: vários profissionais usam o mesmo veículo em turnos distintos
        Schema::create('vehicle_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('shift', 20); // morning, afternoon, night, dawn
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
            $table->timestamps();
            $table->index(['vehicle_id', 'shift']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_assignments');
        Schema::dropIfExists('vehicles');
    }
};
