<?php

use App\Support\Database\ForeignKeyIndexer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marceneiros (ADR-068): fornecedores e cotações a partir da lista de materiais, projetos digitais
 * (pacote congelado + arquivos privados) e vigência dos planos pagos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mc_suppliers', function (Blueprint $t) {
            $t->json('kinds')->nullable()->after('kind');                       // todas as áreas atendidas; `kind` fica como principal
            $t->text('contact_phone')->nullable()->after('about');            // criptografado
            $t->string('contact_email', 160)->nullable()->after('contact_phone');
            $t->string('website', 200)->nullable()->after('contact_email');
            $t->string('review_note', 300)->nullable()->after('status');
        });

        Schema::table('mc_rfqs', function (Blueprint $t) {
            $t->string('code', 14)->nullable()->unique()->after('id');
            $t->string('title', 120)->nullable()->after('code');
            $t->json('kinds')->nullable()->after('items');                     // áreas convidadas
            $t->json('supplier_ids')->nullable()->after('kinds');              // convite direto (nulo = todos da área e região)
            $t->string('uf', 2)->nullable()->after('supplier_ids');
            $t->string('notes', 1000)->nullable()->after('uf');
            $t->foreignId('created_by_user_id')->nullable()->after('notes')->constrained('users')->nullOnDelete();
            $t->foreignId('winner_response_id')->nullable()->after('status')->constrained('mc_rfq_responses')->nullOnDelete();
            $t->timestamp('received_at')->nullable()->after('winner_response_id');
            $t->foreignId('payable_id')->nullable()->after('received_at')->constrained('mc_financial_transactions')->nullOnDelete();
            $t->index(['status', 'closes_at']);
        });

        Schema::table('mc_rfq_responses', function (Blueprint $t) {
            $t->string('status', 10)->default('submitted')->after('valid_until'); // submitted | accepted | declined | withdrawn
            $t->string('notes', 1000)->nullable()->after('status');
            $t->foreignId('user_id')->nullable()->after('notes')->constrained('users')->nullOnDelete();
        });

        Schema::table('mc_digital_products', function (Blueprint $t) {
            $t->foreignId('project_id')->nullable()->after('template_id')->constrained('mc_projects')->nullOnDelete();
            $t->json('package')->nullable()->after('files');                   // retrato do projeto validado (3D, plano, materiais, manual) sem preços
            $t->string('cover_path', 200)->nullable()->after('package');
            $t->string('license_terms', 2000)->nullable()->after('license');
            $t->unsignedInteger('commission_bp')->nullable()->after('price_cents');
            $t->index(['status', 'created_at']);
        });

        Schema::table('mc_orders', function (Blueprint $t) {
            $t->foreignId('digital_product_id')->nullable()->after('quote_id')->constrained('mc_digital_products')->nullOnDelete();
            $t->unsignedInteger('commission_bp')->nullable()->after('commission_cents');
            $t->timestamp('downloaded_at')->nullable()->after('completed_at');
        });

        Schema::table('mc_workshops', function (Blueprint $t) {
            $t->timestamp('plan_expires_at')->nullable()->after('plan_slug');
            $t->string('plan_requested_slug', 40)->nullable()->after('plan_expires_at');
        });

        Schema::table('mc_subscriptions', function (Blueprint $t) {
            $t->string('source', 10)->default('manual')->after('provider_ref');   // manual (equipe ativa depois de receber) | gateway (futuro)
            $t->string('note', 300)->nullable()->after('source');
            $t->foreignId('created_by_user_id')->nullable()->after('note')->constrained('users')->nullOnDelete();
            $t->index(['status', 'ends_at']);
        });

        ForeignKeyIndexer::run(['mc_rfqs', 'mc_rfq_responses', 'mc_digital_products', 'mc_orders', 'mc_subscriptions']);
    }

    public function down(): void
    {
        Schema::table('mc_subscriptions', function (Blueprint $t) {
            $t->dropIndex(['status', 'ends_at']);
            $t->dropConstrainedForeignId('created_by_user_id');
            $t->dropColumn(['source', 'note']);
        });
        Schema::table('mc_workshops', fn (Blueprint $t) => $t->dropColumn(['plan_expires_at', 'plan_requested_slug']));
        Schema::table('mc_orders', function (Blueprint $t) {
            $t->dropConstrainedForeignId('digital_product_id');
            $t->dropColumn(['commission_bp', 'downloaded_at']);
        });
        Schema::table('mc_digital_products', function (Blueprint $t) {
            $t->dropIndex(['status', 'created_at']);
            $t->dropConstrainedForeignId('project_id');
            $t->dropColumn(['package', 'cover_path', 'license_terms', 'commission_bp']);
        });
        Schema::table('mc_rfq_responses', function (Blueprint $t) {
            $t->dropConstrainedForeignId('user_id');
            $t->dropColumn(['status', 'notes']);
        });
        Schema::table('mc_rfqs', function (Blueprint $t) {
            $t->dropIndex(['status', 'closes_at']);
            $t->dropConstrainedForeignId('payable_id');
            $t->dropConstrainedForeignId('winner_response_id');
            $t->dropConstrainedForeignId('created_by_user_id');
            $t->dropUnique(['code']);
            $t->dropColumn(['code', 'title', 'kinds', 'supplier_ids', 'uf', 'notes', 'received_at']);
        });
        Schema::table('mc_suppliers', fn (Blueprint $t) => $t->dropColumn(['kinds', 'contact_phone', 'contact_email', 'website', 'review_note']));
    }
};
