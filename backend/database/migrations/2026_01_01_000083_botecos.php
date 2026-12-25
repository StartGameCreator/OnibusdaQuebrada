<?php

use App\Support\Database\ForeignKeyIndexer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Botecos da Quebrada (ADR-100): guia de bares e restaurantes, cardápio, métricas, patrocinadores e o concurso
 * gastronômico (edições, inscrições, jurados, visitas, avaliações encadeadas por HMAC, prêmios e vencedores).
 * Dinheiro em centavos. Notas em décimos (0 a 100); médias oficiais em centésimos (0 a 1000 = 0,00 a 10,00).
 */
return new class extends Migration
{
    private const CATEGORIES = [
        ['bares-e-botecos', 'Bares e botecos', 'beer'], ['restaurantes', 'Restaurantes', 'utensils'], ['lanchonetes', 'Lanchonetes', 'sandwich'],
        ['hamburguerias', 'Hamburguerias', 'hamburger'], ['pizzarias', 'Pizzarias', 'pizza'], ['espetinhos-e-churrascarias', 'Espetinhos e churrascarias', 'flame'],
        ['comida-caseira', 'Comida caseira', 'soup'], ['marmitarias', 'Marmitarias', 'package'], ['pastelarias', 'Pastelarias', 'croissant'],
        ['sorveterias-e-acai', 'Sorveterias e açaí', 'ice-cream'], ['docerias-e-cafeterias', 'Docerias e cafeterias', 'coffee'],
        ['distribuidoras-e-conveniencias', 'Distribuidoras e conveniências', 'store'],
    ];

    public function up(): void
    {
        Schema::create('bt_categories', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 60)->unique();
            $t->string('name', 60);
            $t->string('icon', 24)->default('utensils');
            $t->unsignedSmallInteger('position')->default(0);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        foreach (self::CATEGORIES as $i => [$slug, $name, $icon]) {
            DB::table('bt_categories')->insert(['slug' => $slug, 'name' => $name, 'icon' => $icon, 'position' => $i + 1, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }

        // Planos para lojistas: preço só no banco; sem cobrança automática (a equipe ativa depois de receber)
        Schema::create('bt_plans', function (Blueprint $t) {
            $t->id();
            $t->string('name', 60);
            $t->string('description', 400)->nullable();
            $t->unsignedInteger('price_cents')->nullable();          // null = a definir (não aparece ao lojista)
            $t->boolean('highlight')->default(false);                // dá destaque pago (sempre marcado "Patrocinado")
            $t->boolean('active')->default(false);
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
        });
        DB::table('bt_plans')->insert(['name' => 'Gratuito', 'description' => 'Página completa, cardápio, fotos, mapa, WhatsApp e números da página.', 'price_cents' => 0,
            'highlight' => false, 'active' => true, 'position' => 1, 'created_at' => now(), 'updated_at' => now()]);

        Schema::create('bt_places', function (Blueprint $t) {
            $t->id();
            $t->foreignId('owner_user_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('category_id')->constrained('bt_categories')->restrictOnDelete();
            $t->string('slug', 80)->unique();
            $t->string('name', 120);
            $t->text('legal_name')->nullable();                      // razão social (criptografada, só dono e equipe)
            $t->text('responsible_name')->nullable();                // criptografado, só dono e equipe
            $t->text('email')->nullable();                           // criptografado, só dono e equipe
            $t->string('phone', 20)->nullable();                     // público
            $t->string('whatsapp', 20)->nullable();                  // comercial; no site só pelo botão (redirecionamento)
            $t->string('about', 2000)->nullable();
            $t->foreignId('municipality_id')->nullable()->constrained('municipalities')->nullOnDelete();
            $t->foreignId('administrative_region_id')->nullable()->constrained('administrative_regions')->nullOnDelete();
            $t->string('neighborhood', 120)->nullable();
            $t->string('address', 200)->nullable();
            $t->string('zip', 8)->nullable();
            $t->decimal('lat', 10, 7)->nullable();
            $t->decimal('lng', 10, 7)->nullable();
            $t->string('google_url', 300)->nullable();
            $t->string('instagram', 60)->nullable();
            $t->string('facebook', 200)->nullable();
            $t->json('hours')->nullable();                           // Engine\Hours::normalizeWeek (aceita virar a madrugada)
            $t->json('payments')->nullable();
            $t->boolean('dine_in')->default(true);
            $t->boolean('pickup')->default(false);
            $t->boolean('delivery')->default(false);
            $t->string('delivery_info', 300)->nullable();
            $t->string('logo_path', 200)->nullable();
            $t->string('cover_path', 200)->nullable();
            $t->string('status', 12)->default('draft');              // draft | pending | published | rejected | paused | suspended
            $t->string('review_note', 400)->nullable();
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('published_at')->nullable();
            $t->foreignId('plan_id')->nullable()->constrained('bt_plans')->nullOnDelete();
            $t->timestamp('featured_until')->nullable();
            $t->string('featured_kind', 10)->nullable();             // paid | prize
            $t->timestamps();
            $t->index(['status', 'category_id']);
            $t->index(['status', 'municipality_id']);
            $t->index(['status', 'published_at']);
        });
        Schema::create('bt_place_photos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('place_id')->constrained('bt_places')->cascadeOnDelete();
            $t->string('kind', 10);                                  // facade | ambience | dish
            $t->string('path', 200);
            $t->json('widths');
            $t->string('placeholder', 400)->nullable();
            $t->string('caption', 120)->nullable();
            $t->boolean('hidden')->default(false);                   // tirada do ar pela equipe
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
        });
        Schema::create('bt_menu_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('place_id')->constrained('bt_places')->cascadeOnDelete();
            $t->string('section', 60)->default('Cardápio');
            $t->string('name', 100);
            $t->string('description', 400)->nullable();
            $t->unsignedInteger('price_cents')->nullable();          // null = "consulte"
            $t->string('photo_path', 200)->nullable();
            $t->boolean('active')->default(true);
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
            $t->index(['active', 'created_at']);
        });
        Schema::create('bt_metrics', function (Blueprint $t) {
            $t->id();
            $t->foreignId('place_id')->constrained('bt_places')->cascadeOnDelete();
            $t->date('day');
            $t->unsignedInteger('views')->default(0);
            $t->unsignedInteger('whatsapp')->default(0);
            $t->unsignedInteger('maps')->default(0);
            $t->unsignedInteger('social')->default(0);
            $t->unique(['place_id', 'day']);
        });

        // ------------------------------------------------------------------ concurso
        Schema::create('bt_editions', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 80)->unique();
            $t->string('name', 120);
            $t->unsignedSmallInteger('year');
            $t->string('summary', 400)->nullable();
            $t->text('rules')->nullable();                           // regulamento oficial (texto da organização)
            $t->foreignId('municipality_id')->nullable()->constrained('municipalities')->nullOnDelete();   // null = todas
            $t->date('entries_from');
            $t->date('entries_until');
            $t->date('visits_from');
            $t->date('visits_until');
            $t->string('status', 10)->default('draft');              // draft | published | finished
            $t->boolean('live_ranking')->default(false);             // ranking parcial público durante as visitas
            $t->unsignedTinyInteger('min_visits')->default(1);       // visitas para entrar na classificação
            $t->json('weights')->nullable();                         // peso inteiro por critério
            $t->json('tiebreakers')->nullable();                     // ordem dos desempates
            $t->string('cover_path', 200)->nullable();
            $t->timestamp('results_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'year']);
        });
        Schema::create('bt_edition_categories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('edition_id')->constrained('bt_editions')->cascadeOnDelete();
            $t->string('name', 80);
            $t->unsignedSmallInteger('position')->default(0);
            $t->unique(['edition_id', 'name']);
        });
        Schema::create('bt_entries', function (Blueprint $t) {
            $t->id();
            $t->string('code', 16)->unique();                        // CB-XXXXXXXX (selo e certificado de participação)
            $t->foreignId('edition_id')->constrained('bt_editions')->restrictOnDelete();
            $t->foreignId('place_id')->constrained('bt_places')->restrictOnDelete();
            $t->foreignId('edition_category_id')->constrained('bt_edition_categories')->restrictOnDelete();
            $t->string('dish_name', 100);
            $t->string('dish_description', 600)->nullable();
            $t->unsignedInteger('dish_price_cents')->nullable();
            $t->string('dish_photo_path', 200)->nullable();
            $t->string('status', 10)->default('pending');            // pending | approved | rejected | withdrawn
            $t->string('review_note', 400)->nullable();
            $t->timestamp('rules_accepted_at');
            $t->timestamp('approved_at')->nullable();
            $t->unsignedSmallInteger('final_position')->nullable();  // congelados na publicação do resultado
            $t->unsignedSmallInteger('final_category_position')->nullable();
            $t->unsignedSmallInteger('final_score')->nullable();     // centésimos
            $t->timestamps();
            $t->unique(['edition_id', 'place_id']);
            $t->index(['edition_id', 'status']);
        });
        Schema::create('bt_jurors', function (Blueprint $t) {
            $t->id();
            $t->foreignId('edition_id')->constrained('bt_editions')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('invited_email', 190);
            $t->string('name', 80);
            $t->string('status', 10)->default('invited');            // invited | active | removed
            $t->timestamp('accepted_at')->nullable();
            $t->timestamps();
            $t->unique(['edition_id', 'invited_email']);
            $t->index(['user_id', 'status']);
        });
        Schema::create('bt_visits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('edition_id')->constrained('bt_editions')->cascadeOnDelete();
            $t->foreignId('entry_id')->constrained('bt_entries')->cascadeOnDelete();
            $t->foreignId('juror_id')->constrained('bt_jurors')->restrictOnDelete();
            $t->date('scheduled_for')->nullable();
            $t->string('status', 10)->default('assigned');           // assigned | done
            $t->timestamps();
            $t->unique(['entry_id', 'juror_id']);
        });
        Schema::create('bt_evaluations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('edition_id')->constrained('bt_editions')->restrictOnDelete();
            $t->foreignId('entry_id')->constrained('bt_entries')->restrictOnDelete();
            $t->foreignId('visit_id')->constrained('bt_visits')->restrictOnDelete();
            $t->foreignId('juror_id')->constrained('bt_jurors')->restrictOnDelete();
            $t->timestamp('visited_at');
            $t->boolean('presence_confirmed');
            $t->unsignedInteger('distance_m')->nullable();           // só a distância até o endereço, nunca a posição do jurado
            $t->json('scores');                                      // item => décimos (0 a 100)
            $t->unsignedSmallInteger('score');                       // média da ficha em centésimos
            $t->text('comment')->nullable();                         // interno, criptografado
            $t->json('photos')->nullable();                          // [{path, sha256}] em disco privado
            $t->string('prev_hash', 64)->nullable();
            $t->string('hash', 64);                                  // HMAC do conteúdo + ficha anterior da edição
            $t->timestamp('submitted_at');
            $t->timestamp('voided_at')->nullable();
            $t->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('void_reason', 400)->nullable();
            $t->index(['edition_id', 'voided_at']);
            $t->index(['entry_id', 'voided_at']);
        });

        Schema::create('bt_sponsors', function (Blueprint $t) {
            $t->id();
            $t->foreignId('edition_id')->nullable()->constrained('bt_editions')->nullOnDelete();   // null = patrocina o portal
            $t->string('name', 100);
            $t->string('tier', 10)->default('apoio');                // master | ouro | prata | apoio
            $t->string('url', 300)->nullable();
            $t->string('logo_path', 200)->nullable();
            $t->string('notes', 600)->nullable();                    // condições combinadas (interno)
            $t->date('starts_on')->nullable();
            $t->date('ends_on')->nullable();
            $t->boolean('active')->default(true);
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
        });
        Schema::create('bt_prizes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('edition_id')->constrained('bt_editions')->cascadeOnDelete();
            $t->foreignId('edition_category_id')->nullable()->constrained('bt_edition_categories')->nullOnDelete();   // null = classificação geral
            $t->foreignId('sponsor_id')->nullable()->constrained('bt_sponsors')->nullOnDelete();
            $t->unsignedSmallInteger('place_position')->nullable();  // 1 = primeiro lugar; null = entregue à mão pela organização
            $t->string('kind', 12)->default('outro');
            $t->string('title', 120);
            $t->string('description', 800)->nullable();
            $t->string('conditions', 800)->nullable();
            $t->unsignedSmallInteger('featured_days')->nullable();   // destaque no portal por N dias
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
        });
        Schema::create('bt_awards', function (Blueprint $t) {
            $t->id();
            $t->string('code', 16)->unique();                        // PR-XXXXXXXX (certificado)
            $t->foreignId('edition_id')->constrained('bt_editions')->restrictOnDelete();
            $t->foreignId('entry_id')->constrained('bt_entries')->restrictOnDelete();
            $t->foreignId('prize_id')->nullable()->constrained('bt_prizes')->nullOnDelete();
            $t->string('title', 120);
            $t->boolean('automatic')->default(true);
            $t->string('status', 10)->default('pending');            // pending | delivered
            $t->timestamp('delivered_at')->nullable();
            $t->string('delivery_note', 400)->nullable();
            $t->timestamps();
            $t->unique(['prize_id', 'entry_id']);
        });

        // Espaço do site no sistema de anúncios do ecossistema (planos, análise e faturas ficam lá)
        if (Schema::hasTable('advertising_placements') && ! DB::table('advertising_placements')->where('key', 'botecos_banner')->exists()) {
            DB::table('advertising_placements')->insert(['key' => 'botecos_banner', 'name' => 'Botecos: banner patrocinado (início e busca)', 'created_at' => now(), 'updated_at' => now()]);
        }

        ForeignKeyIndexer::run(['bt_places', 'bt_place_photos', 'bt_menu_items', 'bt_metrics', 'bt_editions', 'bt_edition_categories', 'bt_entries', 'bt_jurors',
            'bt_visits', 'bt_evaluations', 'bt_sponsors', 'bt_prizes', 'bt_awards']);
    }

    public function down(): void
    {
        foreach (['bt_awards', 'bt_prizes', 'bt_sponsors', 'bt_evaluations', 'bt_visits', 'bt_jurors', 'bt_entries', 'bt_edition_categories', 'bt_editions',
            'bt_metrics', 'bt_menu_items', 'bt_place_photos', 'bt_places', 'bt_plans', 'bt_categories'] as $t) {
            Schema::dropIfExists($t);
        }
        if (Schema::hasTable('advertising_placements')) {
            DB::table('advertising_placements')->where('key', 'botecos_banner')->delete();
        }
    }
};
