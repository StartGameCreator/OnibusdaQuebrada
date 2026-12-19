<?php

use App\Support\Database\ForeignKeyIndexer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ERP/PDV Fase 1 — fundação (ADR-073, docs/ERP_PDV_ARQUITETURA.md): filiais, depósitos, perfis de acesso por marcenaria,
 * módulos por plano (controle desligado por padrão) e canal/filial/vendedor nos pedidos. Cria a Matriz e o Depósito
 * principal das marcenarias que já existem e liga o estoque atual a esse depósito.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mc_branches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('name', 80);
            $t->string('code', 10);
            $t->text('document')->nullable();                 // CNPJ da filial, criptografado
            $t->string('document_masked', 24)->nullable();
            $t->text('address')->nullable();                  // criptografado
            $t->foreignId('municipality_id')->nullable()->constrained('municipalities')->nullOnDelete();
            $t->text('phone')->nullable();                    // criptografado
            $t->boolean('is_main')->default(false);
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['workshop_id', 'code']);
        });

        Schema::create('mc_warehouses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained('mc_branches')->nullOnDelete();
            $t->string('name', 80);
            $t->string('code', 10);
            $t->string('kind', 12)->default('general');       // general | sheets | offcuts | showroom | vehicle
            $t->boolean('is_default')->default(false);
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['workshop_id', 'code']);
        });

        Schema::create('mc_role_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('name', 60);
            $t->string('description', 200)->nullable();
            $t->json('permissions');
            $t->timestamps();
            $t->unique(['workshop_id', 'name']);
        });

        Schema::table('mc_workshop_members', function (Blueprint $t) {
            $t->foreignId('profile_id')->nullable()->after('role')->constrained('mc_role_profiles')->nullOnDelete();
            $t->json('branch_ids')->nullable()->after('profile_id');   // nulo = todas as filiais
        });

        Schema::table('mc_plans', function (Blueprint $t) {
            $t->json('modules')->nullable()->after('limits');
        });
        Schema::table('mc_workshops', function (Blueprint $t) {
            $t->json('module_overrides')->nullable()->after('plan_requested_slug');
        });

        Schema::table('mc_orders', function (Blueprint $t) {
            $t->string('channel', 12)->default('marketplace')->after('kind');   // marketplace | pos | phone | whatsapp | instagram | in_person | site | other
            $t->foreignId('branch_id')->nullable()->after('channel')->constrained('mc_branches')->nullOnDelete();
            $t->foreignId('seller_user_id')->nullable()->after('branch_id')->constrained('users')->nullOnDelete();
            $t->index(['workshop_id', 'paid_at']);
            $t->index(['workshop_id', 'channel']);
        });

        Schema::table('mc_inventory', function (Blueprint $t) {
            $t->foreignId('warehouse_id')->nullable()->after('workshop_id')->constrained('mc_warehouses')->nullOnDelete();
        });

        // Matriz + Depósito principal para quem já existe
        $now = now();
        foreach (DB::table('mc_workshops')->pluck('id') as $wid) {
            $branch = DB::table('mc_branches')->insertGetId(['workshop_id' => $wid, 'name' => 'Matriz', 'code' => 'MAT', 'is_main' => true, 'active' => true, 'created_at' => $now, 'updated_at' => $now]);
            $wh = DB::table('mc_warehouses')->insertGetId(['workshop_id' => $wid, 'branch_id' => $branch, 'name' => 'Depósito principal', 'code' => 'DEP', 'kind' => 'general',
                'is_default' => true, 'active' => true, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('mc_inventory')->where('workshop_id', $wid)->whereNull('warehouse_id')->update(['warehouse_id' => $wh]);
        }

        ForeignKeyIndexer::run(['mc_branches', 'mc_warehouses', 'mc_role_profiles', 'mc_workshop_members', 'mc_orders', 'mc_inventory']);
    }

    public function down(): void
    {
        Schema::table('mc_inventory', fn (Blueprint $t) => $t->dropConstrainedForeignId('warehouse_id'));
        Schema::table('mc_orders', function (Blueprint $t) {
            $t->dropIndex(['workshop_id', 'paid_at']);
            $t->dropIndex(['workshop_id', 'channel']);
            $t->dropConstrainedForeignId('seller_user_id');
            $t->dropConstrainedForeignId('branch_id');
            $t->dropColumn('channel');
        });
        Schema::table('mc_workshops', fn (Blueprint $t) => $t->dropColumn('module_overrides'));
        Schema::table('mc_plans', fn (Blueprint $t) => $t->dropColumn('modules'));
        Schema::table('mc_workshop_members', function (Blueprint $t) {
            $t->dropConstrainedForeignId('profile_id');
            $t->dropColumn('branch_ids');
        });
        Schema::dropIfExists('mc_role_profiles');
        Schema::dropIfExists('mc_warehouses');
        Schema::dropIfExists('mc_branches');
    }
};
