<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('car_listings', function (Blueprint $table) {
            // Ano + combustível na FIPE ("2020-5"); 32000 é 0 km. O mesmo código pode ter mais de um combustível no ano.
            $table->string('fipe_year', 8)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('car_listings', fn (Blueprint $table) => $table->dropColumn('fipe_year'));
    }
};
