<?php

use App\Support\Database\ForeignKeyIndexer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marceneiros (ADR-070): cobrança de serviços de segundo nível — regras por serviço (todas DESLIGADAS),
 * medição de uso, carteira pré-paga (marcenaria ou cliente) e extrato.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mc_charge_rules', function (Blueprint $t) {
            $t->id();
            $t->string('feature', 40)->unique();
            $t->boolean('enabled')->default(false);
            $t->string('payer', 10)->default('workshop');           // workshop | customer
            $t->unsignedInteger('price_cents')->nullable();          // nulo = não definido (liberado)
            $t->unsignedInteger('free_quota_month')->nullable();
            $t->string('notes', 300)->nullable();
            $t->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('mc_usage_events', function (Blueprint $t) {
            $t->id();
            $t->string('feature', 40);
            $t->foreignId('workshop_id')->nullable()->constrained('mc_workshops')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('project_id')->nullable()->constrained('mc_projects')->nullOnDelete();
            $t->string('payer', 10);
            $t->string('mode', 8);                                    // free | quota | wallet | order
            $t->unsignedInteger('amount_cents')->default(0);
            $t->string('status', 10)->default('done');                // done | pending (no orçamento) | billed | cancelled
            $t->foreignId('order_id')->nullable()->constrained('mc_orders')->nullOnDelete();
            $t->char('period', 7);                                    // AAAA-MM
            $t->timestamp('created_at')->nullable();
            $t->index(['feature', 'created_at']);
            $t->index(['workshop_id', 'feature', 'period']);
            $t->index(['user_id', 'feature', 'period']);
            $t->index(['project_id', 'status']);
        });

        Schema::create('mc_wallets', function (Blueprint $t) {
            $t->id();
            $t->string('owner_type', 10);                             // workshop | user
            $t->unsignedBigInteger('owner_id');
            $t->bigInteger('balance_cents')->default(0);
            $t->timestamps();
            $t->unique(['owner_type', 'owner_id']);
        });

        Schema::create('mc_wallet_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('wallet_id')->constrained('mc_wallets')->cascadeOnDelete();
            $t->bigInteger('delta_cents');
            $t->bigInteger('balance_after_cents');
            $t->string('reason', 10);                                 // topup | usage | adjust | refund
            $t->foreignId('usage_event_id')->nullable()->constrained('mc_usage_events')->nullOnDelete();
            $t->string('note', 300)->nullable();
            $t->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at')->nullable();
        });

        $now = now();
        foreach (['project_generate', 'ai_interpret', 'cutting_plan', 'documents_release', 'quote_create', 'rfq_create', 'digital_publish', 'public_assistant'] as $f) {
            DB::table('mc_charge_rules')->insert(['feature' => $f, 'enabled' => false, 'payer' => $f === 'public_assistant' ? 'customer' : 'workshop', 'created_at' => $now, 'updated_at' => $now]);
        }

        ForeignKeyIndexer::run(['mc_charge_rules', 'mc_usage_events', 'mc_wallets', 'mc_wallet_entries']);
    }

    public function down(): void
    {
        Schema::dropIfExists('mc_wallet_entries');
        Schema::dropIfExists('mc_wallets');
        Schema::dropIfExists('mc_usage_events');
        Schema::dropIfExists('mc_charge_rules');
    }
};
