<?php

use App\Support\Database\ForeignKeyIndexer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ERP Fase 7A (ADR-082): assistente com ferramentas fechadas (auditoria de cada pergunta), caixa de avisos persistente
 * e automações de aviso (com registro para não repetir). Serviço cobrável novo entra desligado (ADR-070).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mc_assistant_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('question', 500);                            // já sem dados pessoais (Redactor)
            $t->string('mode', 8);                                  // rules | ai
            $t->string('tool', 30)->nullable();
            $t->json('args')->nullable();
            $t->string('status', 12);                               // ok | no_tool | forbidden | error
            $t->string('error', 300)->nullable();
            $t->timestamp('created_at');
            $t->index(['workshop_id', 'created_at']);
        });

        Schema::create('mc_notifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('workshop_id')->nullable()->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('event', 40);
            $t->string('title', 120);
            $t->string('body', 300)->nullable();
            $t->string('link', 200)->nullable();
            $t->timestamp('read_at')->nullable();
            $t->timestamp('created_at');
            $t->index(['user_id', 'read_at']);
        });

        Schema::create('mc_automation_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('key', 30);                                  // McCatalog::AUTOMATIONS
            $t->string('ref_type', 20);
            $t->unsignedBigInteger('ref_id');
            $t->string('period', 10);                               // dia ou marco do aviso (evita repetir)
            $t->unsignedSmallInteger('recipients')->default(0);
            $t->timestamp('created_at');
            $t->unique(['workshop_id', 'key', 'ref_type', 'ref_id', 'period']);
        });

        $now = now();
        if (! DB::table('mc_charge_rules')->where('feature', 'erp_assistant_ai')->exists()) {
            DB::table('mc_charge_rules')->insert(['feature' => 'erp_assistant_ai', 'enabled' => false, 'payer' => 'workshop', 'created_at' => $now, 'updated_at' => $now]);
        }

        ForeignKeyIndexer::run(['mc_assistant_logs', 'mc_notifications', 'mc_automation_logs']);
    }

    public function down(): void
    {
        DB::table('mc_charge_rules')->where('feature', 'erp_assistant_ai')->delete();
        foreach (['mc_automation_logs', 'mc_notifications', 'mc_assistant_logs'] as $tb) {
            Schema::dropIfExists($tb);
        }
    }
};
