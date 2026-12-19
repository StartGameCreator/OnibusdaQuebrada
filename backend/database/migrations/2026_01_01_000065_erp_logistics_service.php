<?php

use App\Support\Database\ForeignKeyIndexer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP Fase 6A (ADR-080): entregas e montagens (veículos, equipes, agenda, rota, volumes, checklist de carregamento,
 * comprovante, fotos, ocorrências com pedido de peça, termo de conclusão e aceite do cliente), app do montador e
 * assistência técnica (chamados ligados à garantia e às especificações originais, visita, peças, custos, avaliação).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mc_vehicles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('name', 60);
            $t->string('plate', 10)->nullable();
            $t->unsignedInteger('capacity_kg')->nullable();
            $t->decimal('capacity_m3', 6, 2)->nullable();
            $t->string('status', 12)->default('active');           // active | maintenance | inactive
            $t->string('notes', 300)->nullable();
            $t->timestamps();
            $t->unique(['workshop_id', 'name']);
        });

        Schema::create('mc_crews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('name', 60);
            $t->string('kind', 10)->default('both');                // delivery | assembly | both
            $t->foreignId('leader_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->json('member_ids')->nullable();                     // usuários da equipe da marcenaria
            $t->string('external_members', 300)->nullable();        // terceirizados sem conta
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['workshop_id', 'name']);
        });

        Schema::create('mc_deliveries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('code', 16)->nullable();                     // EN-000001
            $t->foreignId('order_id')->nullable()->constrained('mc_orders')->nullOnDelete();
            $t->unsignedBigInteger('ticket_id')->nullable();        // assistência técnica
            $t->string('kind', 12);                                 // delivery | installation | both | assistance
            $t->string('status', 12)->default('scheduled');         // scheduled | loading | in_transit | on_site | completed | failed | cancelled
            $t->timestamp('scheduled_start')->nullable();
            $t->timestamp('scheduled_end')->nullable();
            $t->date('route_date')->nullable();
            $t->unsignedSmallInteger('route_position')->nullable();
            $t->foreignId('vehicle_id')->nullable()->constrained('mc_vehicles')->nullOnDelete();
            $t->foreignId('crew_id')->nullable()->constrained('mc_crews')->nullOnDelete();
            $t->foreignId('driver_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->text('address')->nullable();                        // criptografado
            $t->decimal('lat', 9, 6)->nullable();
            $t->decimal('lng', 9, 6)->nullable();
            $t->string('contact_name', 120)->nullable();
            $t->text('contact_phone')->nullable();                  // criptografado
            $t->json('loading_checklist')->nullable();
            $t->json('tools_checklist')->nullable();
            $t->string('instructions', 2000)->nullable();
            $t->timestamp('departed_at')->nullable();
            $t->timestamp('arrived_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->string('received_by_name', 120)->nullable();
            $t->string('received_by_document', 20)->nullable();     // mascarado
            $t->string('completion_term', 2000)->nullable();        // texto do termo aceito
            $t->string('completion_hash', 64)->nullable();
            $t->unsignedTinyInteger('customer_rating')->nullable();
            $t->string('customer_comment', 1000)->nullable();
            $t->string('failure_reason', 300)->nullable();
            $t->unsignedInteger('labor_minutes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['workshop_id', 'code']);
            $t->index(['workshop_id', 'route_date']);
            $t->index(['workshop_id', 'status']);
        });

        Schema::create('mc_delivery_volumes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('delivery_id')->constrained('mc_deliveries')->cascadeOnDelete();
            $t->string('code', 20);                                 // VOL-<entrega>-<n>
            $t->string('description', 160);
            $t->json('piece_uids')->nullable();                     // peças PC- dentro do volume
            $t->timestamp('loaded_at')->nullable();
            $t->timestamp('delivered_at')->nullable();
            $t->boolean('damaged')->default(false);
            $t->unique(['delivery_id', 'code']);
        });

        Schema::create('mc_service_tickets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('code', 16)->nullable();                     // AT-000001
            $t->foreignId('order_id')->nullable()->constrained('mc_orders')->nullOnDelete();
            $t->foreignId('project_id')->nullable()->constrained('mc_projects')->nullOnDelete();
            $t->foreignId('warranty_id')->nullable()->constrained('mc_warranties')->nullOnDelete();
            $t->foreignId('customer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('customer_id')->nullable()->constrained('mc_customers')->nullOnDelete();
            $t->string('channel', 10);                              // portal | phone | whatsapp | visit | panel
            $t->string('category', 20);                             // McCatalog::SERVICE_CATEGORIES
            $t->string('priority', 8)->default('normal');           // low | normal | high
            $t->text('description');
            $t->string('status', 14)->default('open');              // open | scheduled | in_service | waiting_parts | resolved | closed | rejected
            $t->boolean('under_warranty')->nullable();              // decidido pela marcenaria (sugestão automática pela data)
            $t->string('warranty_note', 300)->nullable();
            $t->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->json('parts')->nullable();                          // peças/ferragens de reposição pelas especificações originais
            $t->unsignedBigInteger('parts_cost_cents')->default(0);
            $t->unsignedInteger('labor_minutes')->default(0);
            $t->unsignedBigInteger('labor_cost_cents')->default(0);
            $t->unsignedBigInteger('travel_cost_cents')->default(0);
            $t->unsignedBigInteger('extra_cost_cents')->default(0);
            $t->unsignedBigInteger('total_cost_cents')->default(0);
            $t->boolean('cost_complete')->default(true);
            $t->string('charged_to', 10)->default('workshop');      // workshop | customer
            $t->foreignId('receivable_id')->nullable()->constrained('mc_financial_transactions')->nullOnDelete();
            $t->foreignId('production_order_id')->nullable()->constrained('mc_production_orders')->nullOnDelete();
            $t->string('resolution', 1000)->nullable();
            $t->unsignedTinyInteger('customer_rating')->nullable();
            $t->string('customer_comment', 1000)->nullable();
            $t->timestamp('resolved_at')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['workshop_id', 'code']);
            $t->index(['workshop_id', 'status']);
        });

        Schema::create('mc_ticket_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained('mc_service_tickets')->cascadeOnDelete();
            $t->string('kind', 16);                                 // opened | status | note | visit | parts | cost | rating
            $t->string('body', 1000)->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->boolean('by_customer')->default(false);
            $t->timestamp('created_at');
        });

        Schema::create('mc_delivery_occurrences', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('delivery_id')->constrained('mc_deliveries')->cascadeOnDelete();
            $t->string('kind', 16);                                 // McCatalog::OCCURRENCE_KINDS
            $t->string('description', 1000);
            $t->json('parts_needed')->nullable();                   // pedido de peças adicionais
            $t->string('status', 10)->default('open');              // open | resolved
            $t->string('resolution', 500)->nullable();
            $t->foreignId('ticket_id')->nullable()->constrained('mc_service_tickets')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('mc_logistics_photos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('delivery_id')->nullable()->constrained('mc_deliveries')->cascadeOnDelete();
            $t->foreignId('occurrence_id')->nullable()->constrained('mc_delivery_occurrences')->cascadeOnDelete();
            $t->foreignId('ticket_id')->nullable()->constrained('mc_service_tickets')->cascadeOnDelete();
            $t->string('kind', 12);                                 // loading | before | after | proof | signature | occurrence | ticket
            $t->string('path', 200);                                // disco privado
            $t->unsignedInteger('bytes');
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->boolean('by_customer')->default(false);
            $t->timestamp('created_at');
        });

        ForeignKeyIndexer::run(['mc_vehicles', 'mc_crews', 'mc_deliveries', 'mc_delivery_volumes', 'mc_service_tickets', 'mc_ticket_events', 'mc_delivery_occurrences', 'mc_logistics_photos']);
    }

    public function down(): void
    {
        foreach (['mc_logistics_photos', 'mc_delivery_occurrences', 'mc_ticket_events', 'mc_service_tickets', 'mc_delivery_volumes', 'mc_deliveries', 'mc_crews', 'mc_vehicles'] as $tb) {
            Schema::dropIfExists($tb);
        }
    }
};
