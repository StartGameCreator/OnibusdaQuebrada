<?php

use App\Support\Database\ForeignKeyIndexer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Marceneiros (ADR-071): cobranças recebidas pela PLATAFORMA (recarga de carteira e plano), pelo Mercado Pago da própria plataforma. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mc_platform_charges', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 60)->unique();                 // external_reference (plat_…)
            $t->string('kind', 12);                                // wallet_topup | plan
            $t->string('owner_type', 10);                          // workshop | user
            $t->unsignedBigInteger('owner_id');
            $t->foreignId('plan_id')->nullable()->constrained('mc_plans')->nullOnDelete();
            $t->unsignedSmallInteger('periods')->default(1);
            $t->unsignedInteger('amount_cents');
            $t->string('status', 10)->default('pending');          // pending | approved | rejected | refunded | cancelled
            $t->string('preference_id', 80)->nullable();
            $t->string('provider_payment_id', 40)->nullable();
            $t->json('provider_data')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['owner_type', 'owner_id', 'status']);
        });
        ForeignKeyIndexer::run(['mc_platform_charges']);
    }

    public function down(): void
    {
        Schema::dropIfExists('mc_platform_charges');
    }
};
