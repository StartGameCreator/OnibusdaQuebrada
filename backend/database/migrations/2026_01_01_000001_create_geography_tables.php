<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('states', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->char('uf', 2)->unique();
            $table->string('ibge_code', 2)->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('municipalities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('state_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            $table->string('ibge_code', 7)->nullable()->unique();
            $table->boolean('is_federal_district')->default(false);
            $table->boolean('is_active')->default(true);
            $table->decimal('center_lat', 10, 7)->nullable();
            $table->decimal('center_lng', 10, 7)->nullable();
            $table->timestamps();
            $table->unique(['state_id', 'name']);
        });

        // Regiões Administrativas do DF (ou subdivisões equivalentes de outros municípios)
        Schema::create('administrative_regions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('municipality_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            $table->string('code', 20)->nullable();
            $table->boolean('is_active')->default(true);
            $table->decimal('center_lat', 10, 7)->nullable();
            $table->decimal('center_lng', 10, 7)->nullable();
            $table->timestamps();
            $table->unique(['municipality_id', 'name']);
        });

        Schema::create('neighborhoods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('municipality_id')->constrained()->restrictOnDelete();
            $table->foreignId('administrative_region_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->timestamps();
            $table->unique(['municipality_id', 'administrative_region_id', 'name'], 'neighborhoods_unique_name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('neighborhoods');
        Schema::dropIfExists('administrative_regions');
        Schema::dropIfExists('municipalities');
        Schema::dropIfExists('states');
    }
};
