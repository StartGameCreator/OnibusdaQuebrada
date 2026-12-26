<?php

use App\Domains\Mecanica\Support\MeRegion;
use App\Support\Database\ForeignKeyIndexer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Mecânicos da Quebrada (ADR-102): oficinas, equipe, serviços, fotos, vídeos, avaliações internas, agendamento com
 * recursos (mecânico, elevador, box, equipamento) e Google Agenda por oficina. Dinheiro em centavos; notas em
 * centésimos (100 a 500 = 1,00 a 5,00). Nota do Google nunca é gravada: a política do Google só permite guardar o Place ID.
 */
return new class extends Migration
{
    private const CATEGORIES = [
        ['Mecânica geral', 'cog'], ['Elétrica automotiva', 'zap'], ['Injeção eletrônica', 'cpu'], ['Funilaria', 'hammer'], ['Pintura', 'paint'], ['Ar-condicionado', 'snowflake'],
        ['Suspensão', 'activity'], ['Direção', 'compass'], ['Freios', 'disc'], ['Câmbio manual', 'cog'], ['Câmbio automático', 'cog'], ['Retífica de motores', 'gauge'],
        ['Troca de óleo', 'droplet'], ['Pneus', 'disc'], ['Alinhamento', 'compass'], ['Balanceamento', 'gauge'], ['Escapamentos', 'wind'], ['Diagnóstico eletrônico', 'cpu'],
        ['Preparação automotiva', 'gauge'], ['Autopeças', 'package'], ['Centro automotivo', 'car'], ['Mecânica diesel', 'truck'], ['Mecânica de motocicletas', 'bike'],
    ];

    private const TABLES = ['me_workshops', 'me_workshop_category', 'me_members', 'me_services', 'me_photos', 'me_videos', 'me_resources', 'me_blocks', 'me_bookings', 'me_booking_resource',
        'me_booking_events', 'me_reviews', 'me_reports', 'me_metrics', 'me_google_connections', 'me_google_busy', 'me_sync_logs', 'me_notifications'];

    public function up(): void
    {
        Schema::create('me_categories', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 60)->unique();
            $t->string('name', 60);
            $t->string('icon', 24)->default('cog');
            $t->unsignedSmallInteger('position')->default(0);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        foreach (self::CATEGORIES as $i => [$name, $icon]) {
            DB::table('me_categories')->insert(['slug' => Str::slug($name), 'name' => $name, 'icon' => $icon, 'position' => $i + 1, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }

        // Cidades em destaque no site. O endereço da página é o slug do IBGE (luziania-go); outra cidade ganha página ao ter oficina aprovada.
        Schema::create('me_cities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('municipality_id')->unique()->constrained('municipalities')->cascadeOnDelete();
            $t->string('intro', 600)->nullable();
            $t->boolean('active')->default(true);
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
        });

        Schema::create('me_workshops', function (Blueprint $t) {
            $t->id();
            $t->foreignId('owner_user_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('main_category_id')->nullable()->constrained('me_categories')->nullOnDelete();
            $t->string('slug', 210)->unique();                       // nome-cidade-uf
            $t->string('name', 120);
            $t->text('legal_name')->nullable();                      // criptografados: só a oficina e a equipe
            $t->text('responsible_name')->nullable();
            $t->text('document')->nullable();                        // CPF ou CNPJ
            $t->string('document_hash', 64)->nullable()->index();    // HMAC: acha cadastro repetido sem abrir o número
            $t->text('email')->nullable();
            $t->string('phone', 20)->nullable();                     // público
            $t->string('whatsapp', 20)->nullable();                  // só pelo botão (redirecionamento)
            $t->string('whatsapp_message', 400)->nullable();         // null = mensagem padrão do marketplace
            $t->string('about', 3000)->nullable();
            $t->string('address', 200)->nullable();
            $t->string('address_number', 20)->nullable();
            $t->string('complement', 100)->nullable();
            $t->string('neighborhood', 120)->nullable();
            $t->string('zip', 8)->nullable();
            $t->foreignId('municipality_id')->nullable()->constrained('municipalities')->nullOnDelete();   // cidade e estado (IBGE)
            $t->char('country', 2)->default('BR');
            $t->decimal('lat', 10, 7)->nullable();                   // ponto marcado pela oficina, nunca copiado do Google
            $t->decimal('lng', 10, 7)->nullable();
            $t->string('timezone', 40)->default('America/Sao_Paulo');
            $t->string('website', 300)->nullable();
            $t->string('instagram', 60)->nullable();
            $t->string('facebook', 200)->nullable();
            $t->string('youtube', 200)->nullable();
            $t->json('hours')->nullable();
            $t->string('logo_path', 200)->nullable();
            $t->string('status', 12)->default('draft');              // draft | pending | reviewing | approved | rejected | suspended
            $t->boolean('paused')->default(false);                   // a própria oficina tirou do ar
            $t->string('review_note', 400)->nullable();
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->string('google_place_id', 300)->nullable()->unique();   // único dado do Places que pode ser guardado
            $t->string('google_state', 10)->default('none');         // none | found | claimed | verified
            $t->string('google_url', 300)->nullable();               // link colado pela oficina
            $t->timestamp('google_verified_at')->nullable();
            $t->string('google_verified_by', 10)->nullable();        // business (API oficial) | staff (documento conferido)
            $t->unsignedSmallInteger('rating_avg')->nullable();      // só avaliações internas, em centésimos
            $t->unsignedInteger('rating_count')->default(0);
            $t->boolean('booking_enabled')->default(false);
            $t->json('booking')->nullable();                         // Engine\BookingRules
            $t->timestamp('featured_until')->nullable();
            $t->timestamps();
            $t->softDeletes();
            $t->index(['status', 'municipality_id']);
            $t->index(['status', 'approved_at']);
            $t->index(['lat', 'lng']);
        });
        Schema::create('me_workshop_category', function (Blueprint $t) {
            $t->foreignId('workshop_id')->constrained('me_workshops')->cascadeOnDelete();
            $t->foreignId('category_id')->constrained('me_categories')->cascadeOnDelete();
            $t->primary(['workshop_id', 'category_id']);
        });
        Schema::create('me_members', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('me_workshops')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('invited_email', 190);
            $t->string('role', 10);                                  // owner | manager | attendant
            $t->string('status', 10)->default('invited');            // invited | active
            $t->timestamps();
            $t->unique(['workshop_id', 'invited_email']);
            $t->index(['user_id', 'status']);
        });

        Schema::create('me_services', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('me_workshops')->cascadeOnDelete();
            $t->foreignId('category_id')->nullable()->constrained('me_categories')->nullOnDelete();
            $t->string('name', 100);
            $t->string('description', 600)->nullable();
            $t->string('photo_path', 200)->nullable();
            $t->unsignedInteger('price_from_cents')->nullable();     // null = sob consulta
            $t->boolean('needs_assessment')->default(true);          // preço depende de avaliação presencial
            $t->string('estimated_time', 60)->nullable();            // prazo do serviço, em texto
            $t->boolean('bookable')->default(false);
            $t->unsignedSmallInteger('duration_min')->default(60);   // tempo reservado na agenda
            $t->json('needs')->nullable();                           // {"mechanic":1,"lift":1}
            $t->boolean('active')->default(true);
            $t->boolean('hidden')->default(false);                   // tirado do ar pela equipe
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
        });
        Schema::create('me_photos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('me_workshops')->cascadeOnDelete();
            $t->string('kind', 12);
            $t->string('path', 200);
            $t->json('widths');
            $t->string('placeholder', 400)->nullable();
            $t->string('caption', 140)->nullable();
            $t->boolean('is_main')->default(false);
            $t->boolean('hidden')->default(false);
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
        });
        Schema::create('me_videos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('me_workshops')->cascadeOnDelete();
            $t->string('youtube_id', 11);
            $t->boolean('vertical')->default(false);
            $t->string('title', 120);
            $t->string('description', 600)->nullable();
            $t->string('kind', 14);
            $t->boolean('is_main')->default(false);
            $t->boolean('hidden')->default(false);
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
            $t->unique(['workshop_id', 'youtube_id']);
        });

        // ------------------------------------------------------------------ agenda
        Schema::create('me_resources', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('me_workshops')->cascadeOnDelete();
            $t->string('kind', 10);                                  // mechanic | lift | box | equipment
            $t->string('name', 60);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('me_blocks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('me_workshops')->cascadeOnDelete();
            $t->foreignId('resource_id')->nullable()->constrained('me_resources')->cascadeOnDelete();   // null = oficina inteira
            $t->string('kind', 10)->default('manual');               // holiday | vacation | dayoff | manual
            $t->string('reason', 120)->nullable();
            $t->timestamp('starts_at');
            $t->timestamp('ends_at');
            $t->timestamps();
            $t->index(['workshop_id', 'starts_at', 'ends_at']);
        });
        Schema::create('me_bookings', function (Blueprint $t) {
            $t->id();
            $t->string('code', 12)->unique();                        // MQ-XXXXXXXX
            $t->string('token_hash', 64)->unique();                  // link de acompanhamento sem conta
            $t->string('request_key', 40);                           // toque duplo não vira dois pedidos
            $t->foreignId('workshop_id')->constrained('me_workshops')->restrictOnDelete();
            $t->foreignId('service_id')->nullable()->constrained('me_services')->nullOnDelete();
            $t->foreignId('category_id')->nullable()->constrained('me_categories')->nullOnDelete();
            $t->string('service_name', 100);
            $t->foreignId('customer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->text('customer_name')->nullable();                   // criptografados
            $t->text('customer_phone')->nullable();
            $t->string('phone_hash', 64)->nullable();
            $t->text('customer_whatsapp')->nullable();
            $t->text('customer_email')->nullable();
            $t->string('vehicle_make', 40)->nullable();
            $t->string('vehicle_model', 60)->nullable();
            $t->unsignedSmallInteger('vehicle_year')->nullable();
            $t->text('vehicle_plate')->nullable();                   // criptografada
            $t->unsignedInteger('vehicle_km')->nullable();
            $t->text('problem')->nullable();                         // criptografados
            $t->text('notes')->nullable();
            $t->timestamp('starts_at');
            $t->timestamp('ends_at');
            $t->string('status', 10)->default('pending');            // pending | confirmed | in_service | done | cancelled | refused | no_show
            $t->string('source', 6)->default('site');                // site | panel
            $t->string('reason', 300)->nullable();
            $t->string('closed_by', 10)->nullable();                 // customer | workshop | system
            $t->timestamp('confirmed_at')->nullable();
            $t->timestamp('done_at')->nullable();
            $t->timestamp('reminded_at')->nullable();
            $t->timestamp('consent_at')->nullable();
            $t->timestamp('anonymized_at')->nullable();
            // Google Agenda: o banco é a fonte principal; aqui fica o vínculo e a situação do espelho
            $t->string('sync_status', 10)->default('none');          // none | pending | synced | conflict | error
            $t->string('google_event_id', 80)->nullable();
            $t->string('google_calendar_id', 200)->nullable();
            $t->string('sync_note', 300)->nullable();
            $t->timestamp('external_starts_at')->nullable();         // horário mudado direto no Google, à espera de decisão
            $t->timestamp('external_ends_at')->nullable();
            $t->unsignedSmallInteger('sync_attempts')->default(0);
            $t->timestamp('synced_at')->nullable();
            $t->timestamps();
            $t->unique(['workshop_id', 'request_key']);
            $t->index(['workshop_id', 'starts_at', 'status']);
            $t->index(['status', 'starts_at']);
            $t->index(['workshop_id', 'phone_hash']);
            $t->index('sync_status');
        });
        Schema::create('me_booking_resource', function (Blueprint $t) {
            $t->foreignId('booking_id')->constrained('me_bookings')->cascadeOnDelete();
            $t->foreignId('resource_id')->constrained('me_resources')->cascadeOnDelete();
            $t->primary(['booking_id', 'resource_id']);
        });
        Schema::create('me_booking_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('booking_id')->constrained('me_bookings')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('actor', 10);                                 // customer | workshop | system
            $t->string('action', 20);
            $t->string('note', 300)->nullable();
            $t->timestamp('created_at');
        });

        // ------------------------------------------------------------------ avaliações e denúncias
        Schema::create('me_reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('me_workshops')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('booking_id')->nullable()->constrained('me_bookings')->nullOnDelete();   // serviço realizado e confirmado
            $t->unsignedTinyInteger('service_score');                // atendimento
            $t->unsignedTinyInteger('quality_score');
            $t->unsignedTinyInteger('deadline_score');
            $t->unsignedTinyInteger('organization_score');
            $t->unsignedTinyInteger('value_score');
            $t->unsignedSmallInteger('score');                       // média das cinco, em centésimos
            $t->string('comment', 1000)->nullable();
            $t->string('reply', 1000)->nullable();
            $t->timestamp('replied_at')->nullable();
            $t->string('status', 8)->default('visible');             // visible | hidden
            $t->timestamps();
            $t->unique(['workshop_id', 'user_id']);                  // uma por pessoa em cada oficina (dá para editar)
            $t->index(['workshop_id', 'status']);
        });
        Schema::create('me_reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('me_workshops')->cascadeOnDelete();
            $t->string('target', 8);                                 // workshop | review | photo | video
            $t->unsignedBigInteger('target_id');
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('reason', 16);
            $t->string('note', 400)->nullable();
            $t->string('snapshot', 1000)->nullable();                // cópia do que foi denunciado
            $t->string('status', 10)->default('open');               // open | accepted | dismissed
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
            $t->unique(['target', 'target_id', 'user_id']);
            $t->index('status');
        });
        Schema::create('me_metrics', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('me_workshops')->cascadeOnDelete();
            $t->date('day');
            foreach (['views', 'whatsapp', 'calls', 'maps', 'site', 'social', 'shares', 'videos'] as $c) {
                $t->unsignedInteger($c)->default(0);
            }
            $t->unique(['workshop_id', 'day']);
        });

        // ------------------------------------------------------------------ Google
        Schema::create('me_google_connections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('me_workshops')->cascadeOnDelete();
            $t->string('purpose', 8);                                // calendar | business
            $t->foreignId('connected_by')->nullable()->constrained('users')->nullOnDelete();
            $t->text('email')->nullable();                           // criptografados
            $t->string('email_hash', 64)->nullable()->index();
            $t->text('refresh_token');
            $t->text('access_token')->nullable();
            $t->timestamp('access_expires_at')->nullable();
            $t->string('scopes', 1000)->nullable();
            $t->string('calendar_id', 200)->nullable();
            $t->string('calendar_name', 200)->nullable();
            $t->string('status', 10)->default('active');             // active | reconnect
            $t->text('sync_token')->nullable();
            $t->timestamp('last_sync_at')->nullable();
            $t->string('last_error', 300)->nullable();
            $t->timestamps();
            $t->unique(['workshop_id', 'purpose']);
        });
        // Compromissos criados direto no Google: só início e fim, nunca título nem convidados
        Schema::create('me_google_busy', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('me_workshops')->cascadeOnDelete();
            $t->string('event_hash', 64);
            $t->timestamp('starts_at');
            $t->timestamp('ends_at');
            $t->unique(['workshop_id', 'event_hash']);
            $t->index(['workshop_id', 'starts_at', 'ends_at']);
        });
        Schema::create('me_sync_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('me_workshops')->cascadeOnDelete();
            $t->foreignId('booking_id')->nullable()->constrained('me_bookings')->cascadeOnDelete();
            $t->string('action', 20);
            $t->boolean('ok');
            $t->string('message', 300)->nullable();
            $t->timestamp('created_at')->index();
        });
        Schema::create('me_notifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('me_workshops')->cascadeOnDelete();
            $t->foreignId('booking_id')->nullable()->constrained('me_bookings')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $t->string('event', 20);
            $t->string('channel', 10);                               // internal | email | whatsapp
            $t->string('title', 120);
            $t->string('body', 500);
            $t->string('link', 200)->nullable();
            $t->string('status', 12);                                // delivered | queued | sent | failed | unavailable
            $t->string('error', 200)->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('read_at')->nullable();
            $t->timestamp('created_at');
            $t->index(['user_id', 'channel', 'read_at']);
            $t->index(['channel', 'status']);
        });

        if (Schema::hasTable('advertising_placements') && ! DB::table('advertising_placements')->where('key', 'mecanicos_banner')->exists()) {
            DB::table('advertising_placements')->insert(['key' => 'mecanicos_banner', 'name' => 'Mecânicos: banner patrocinado (início e busca)', 'created_at' => now(), 'updated_at' => now()]);
        }
        ForeignKeyIndexer::run(self::TABLES);
        MeRegion::install();
    }

    public function down(): void
    {
        foreach ([...array_reverse(self::TABLES), 'me_cities', 'me_categories'] as $t) {
            Schema::dropIfExists($t);
        }
        if (Schema::hasTable('advertising_placements')) {
            DB::table('advertising_placements')->where('key', 'mecanicos_banner')->delete();
        }
    }
};
