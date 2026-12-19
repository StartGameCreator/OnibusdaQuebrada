<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Profissionais: "Em atendimento" — online, mas ocupado cumprindo uma demanda (bolinha amarela). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pro_profiles', function (Blueprint $t) {
            $t->timestamp('busy_since')->nullable()->after('live_at');
            $t->foreignId('busy_order_id')->nullable()->after('busy_since')->constrained('pro_orders')->nullOnDelete();
        });
        Schema::table('pro_availability_sessions', function (Blueprint $t) {
            $t->unsignedInteger('busy_minutes')->default(0)->after('pings');
        });
    }

    public function down(): void
    {
        Schema::table('pro_availability_sessions', fn (Blueprint $t) => $t->dropColumn('busy_minutes'));
        Schema::table('pro_profiles', function (Blueprint $t) {
            $t->dropConstrainedForeignId('busy_order_id');
            $t->dropColumn('busy_since');
        });
    }
};
