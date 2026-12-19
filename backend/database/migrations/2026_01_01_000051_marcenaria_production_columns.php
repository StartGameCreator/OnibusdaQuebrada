<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marceneiros fase 3 (ADR-065): ligação da ferragem do catálogo à chave do motor, escolha de materiais por uso
 * no projeto e resumo do plano de corte (por material, heurística usada, erros).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mc_hardware', function (Blueprint $t) {
            $t->string('engine_key', 40)->nullable()->after('category'); // ex.: dobradica_35, corredica_telescopica
            $t->index(['workshop_id', 'engine_key']);
        });
        Schema::table('mc_projects', function (Blueprint $t) {
            $t->json('material_choices')->nullable()->after('commercial_mode'); // {"carcass_18": material_id, …, "edge": {"0.45": material_id}}
        });
        Schema::table('mc_cutting_plans', function (Blueprint $t) {
            $t->json('summary')->nullable()->after('utilization');
            $t->timestamp('finalized_at')->nullable()->after('status');
            $t->foreignId('finalized_by_user_id')->nullable()->after('finalized_at')->constrained('users')->nullOnDelete();
            $t->index(['project_version_id', 'status']);
        });
        Schema::table('mc_material_offcuts', function (Blueprint $t) {
            $t->index(['workshop_id', 'material_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('mc_material_offcuts', fn (Blueprint $t) => $t->dropIndex(['workshop_id', 'material_id', 'status']));
        Schema::table('mc_cutting_plans', function (Blueprint $t) {
            $t->dropIndex(['project_version_id', 'status']);
            $t->dropConstrainedForeignId('finalized_by_user_id');
            $t->dropColumn(['summary', 'finalized_at']);
        });
        Schema::table('mc_projects', fn (Blueprint $t) => $t->dropColumn('material_choices'));
        Schema::table('mc_hardware', function (Blueprint $t) {
            $t->dropIndex(['workshop_id', 'engine_key']);
            $t->dropColumn('engine_key');
        });
    }
};
