<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('car_advertisers', function (Blueprint $table) {
            // CPF do anunciante particular: criptografado, nunca público; o HMAC impede o mesmo CPF em duas contas
            $table->text('cpf')->nullable();
            $table->string('cpf_hash', 64)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('car_advertisers', function (Blueprint $table) {
            $table->dropUnique(['cpf_hash']);
            $table->dropColumn(['cpf', 'cpf_hash']);
        });
    }
};
