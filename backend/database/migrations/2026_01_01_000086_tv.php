<?php

use App\Support\Database\ForeignKeyIndexer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * TV da Quebrada (ADR-103): canais e categorias, programas, temporadas, episódios, mídia (só o endereço do vídeo, nunca o
 * arquivo), grade, transmissões ao vivo, banners, blocos do início, audiência somada por dia e denúncias. Horários em UTC;
 * o fuso da emissora fica em tv_settings. Nenhum programa de exemplo é criado: só os canais pedidos.
 */
return new class extends Migration
{
    /** Canais e categorias da especificação: slug => [nome, ícone, descrição, categorias]. */
    private const CHANNELS = [
        'noticiarios' => ['Noticiários', 'newspaper', 'Notícias, entrevistas e reportagens da nossa região.', ['Notícias locais', 'Notícias das cidades', 'Entrevistas', 'Reportagens', 'Jornalismo comunitário', 'Cobertura de eventos', 'Interesse público', 'Empreendedorismo', 'Utilidade pública']],
        'cultura' => ['Cultura', 'music', 'Shows, bandas locais, cantores independentes e a arte feita aqui.', ['Shows', 'Bandas locais', 'Cantores independentes', 'Música regional', 'Música popular brasileira', 'Apresentações culturais', 'Festivais', 'Dança', 'Teatro', 'Artesanato', 'Entrevistas com artistas', 'Eventos culturais']],
        'lazer' => ['Lazer', 'party', 'Eventos, festas, esporte e diversão para toda a família.', ['Eventos', 'Festas', 'Entretenimento', 'Esportes e recreação', 'Programação familiar', 'Feiras', 'Eventos comunitários', 'Agenda cultural', 'Variedades']],
        'turismo' => ['Turismo', 'mountain', 'Cachoeiras, trilhas, passeios e destinos perto de casa.', ['Pontos turísticos', 'Cachoeiras', 'Parques', 'Passeios', 'Trilhas', 'Destinos regionais', 'Hotéis', 'Pousadas', 'Turismo rural', 'Experiências locais', 'Profissionais do turismo']],
        'gastronomia' => ['Gastronomia', 'utensils', 'Restaurantes, botecos, receitas e a comida da região.', ['Restaurantes', 'Bares', 'Botecos', 'Comida regional', 'Receitas', 'Culinária', 'Chefs', 'Empreendedores gastronômicos', 'Avaliações', 'Programas de culinária']],
        'moda' => ['Moda', 'shirt', 'Desfiles, tendências, estilistas e lojas daqui.', ['Moda feminina', 'Moda masculina', 'Moda infantil', 'Desfiles', 'Tendências', 'Estilistas', 'Lojas locais', 'Moda independente', 'Beleza', 'Entrevistas com profissionais', 'Coleções']],
    ];

    private const TABLES = ['tv_categories', 'tv_people', 'tv_media', 'tv_programs', 'tv_program_people', 'tv_seasons', 'tv_episodes', 'tv_streams', 'tv_slots', 'tv_banners', 'tv_blocks', 'tv_metrics', 'tv_visits', 'tv_history', 'tv_watchlist', 'tv_reports', 'tv_settings'];

    public function up(): void
    {
        Schema::create('tv_categories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('parent_id')->nullable()->constrained('tv_categories')->cascadeOnDelete();   // nulo = canal do menu
            $t->string('slug', 80)->unique();
            $t->string('name', 60);
            $t->string('description', 300)->nullable();
            $t->string('icon', 24)->default('tv');
            $t->string('image_path', 200)->nullable();
            $t->unsignedSmallInteger('position')->default(0);
            $t->boolean('in_menu')->default(true);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('tv_people', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100);
            $t->string('bio', 600)->nullable();
            $t->string('photo_path', 200)->nullable();
            $t->timestamps();
        });

        // Só o endereço do vídeo e os direitos de exibição. O arquivo fica no YouTube ou na hospedagem de mídia.
        Schema::create('tv_media', function (Blueprint $t) {
            $t->id();
            $t->string('provider', 12);                              // youtube, mp4, hls
            $t->string('ref', 600);
            $t->char('ref_hash', 64)->unique();                      // o mesmo vídeo não entra duas vezes
            $t->unsignedInteger('duration_seconds')->nullable();
            $t->string('owner_name', 160)->nullable();               // responsável pelo conteúdo
            $t->string('rights', 20)->nullable();                    // TvCatalog::RIGHTS
            $t->string('origin', 200)->nullable();                   // de onde veio
            $t->string('rights_note', 500)->nullable();              // autorização, licença, contrato
            $t->date('rights_until')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('tv_programs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('category_id')->constrained('tv_categories')->restrictOnDelete();
            $t->foreignId('subcategory_id')->nullable()->constrained('tv_categories')->nullOnDelete();
            $t->string('slug', 120)->unique();
            $t->string('title', 120);
            $t->string('subtitle', 160)->nullable();
            $t->text('description')->nullable();
            $t->string('kind', 10)->default('single');               // single, series
            $t->string('rating', 3)->default('L');
            $t->string('status', 12)->default('draft');              // draft, review, rejected, published, unpublished
            $t->dateTime('publish_at')->nullable();
            $t->boolean('featured')->default(false);
            $t->unsignedInteger('position')->default(0);
            $t->string('cover_path', 200)->nullable();
            $t->string('banner_path', 200)->nullable();
            $t->string('sponsor_name', 120)->nullable();
            $t->string('review_note', 400)->nullable();
            $t->dateTime('submitted_at')->nullable();
            $t->dateTime('suggested_at')->nullable();                // sugestão de horário do colaborador
            $t->string('suggestion_note', 300)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
            $t->index(['status', 'publish_at']);
            $t->index(['category_id', 'status', 'publish_at']);
        });

        Schema::create('tv_program_people', function (Blueprint $t) {
            $t->id();
            $t->foreignId('program_id')->constrained('tv_programs')->cascadeOnDelete();
            $t->foreignId('person_id')->constrained('tv_people')->cascadeOnDelete();
            $t->string('role', 8)->default('host');                  // host, guest
            $t->unsignedSmallInteger('position')->default(0);
            $t->unique(['program_id', 'person_id', 'role']);
        });

        Schema::create('tv_seasons', function (Blueprint $t) {
            $t->id();
            $t->foreignId('program_id')->constrained('tv_programs')->cascadeOnDelete();
            $t->unsignedSmallInteger('number');
            $t->string('title', 120)->nullable();
            $t->timestamps();
            $t->unique(['program_id', 'number']);
        });

        Schema::create('tv_episodes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('program_id')->constrained('tv_programs')->cascadeOnDelete();
            $t->foreignId('season_id')->nullable()->constrained('tv_seasons')->nullOnDelete();
            $t->foreignId('media_id')->nullable()->constrained('tv_media')->nullOnDelete();
            $t->string('slug', 120);
            $t->unsignedSmallInteger('number')->nullable();
            $t->string('title', 120);
            $t->text('description')->nullable();
            $t->string('cover_path', 200)->nullable();
            $t->string('status', 12)->default('draft');              // draft, review, published, unpublished
            $t->dateTime('publish_at')->nullable();
            $t->unsignedInteger('position')->default(0);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
            $t->unique(['program_id', 'slug']);
            $t->index(['program_id', 'status', 'publish_at']);
        });

        Schema::create('tv_streams', function (Blueprint $t) {
            $t->id();
            $t->string('title', 120);
            $t->string('description', 600)->nullable();
            $t->foreignId('category_id')->nullable()->constrained('tv_categories')->nullOnDelete();
            $t->foreignId('program_id')->nullable()->constrained('tv_programs')->nullOnDelete();
            $t->string('provider', 12);                              // youtube, hls
            $t->string('ref', 600);
            $t->string('cover_path', 200)->nullable();
            $t->string('rating', 3)->default('L');
            $t->string('owner_name', 160)->nullable();
            $t->string('rights', 20)->nullable();
            $t->string('rights_note', 500)->nullable();
            $t->dateTime('starts_at');
            $t->dateTime('ends_at')->nullable();
            $t->string('status', 10)->default('scheduled');          // scheduled, live, ended, cancelled
            $t->string('signal', 10)->nullable();                    // ok, none, unchecked (resultado da última conferência)
            $t->unsignedSmallInteger('fails')->default(0);
            $t->dateTime('checked_at')->nullable();
            $t->dateTime('live_at')->nullable();
            $t->dateTime('ended_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['status', 'starts_at']);
        });

        Schema::create('tv_slots', function (Blueprint $t) {
            $t->id();
            $t->dateTime('starts_at')->index();
            $t->dateTime('ends_at');
            $t->foreignId('program_id')->nullable()->constrained('tv_programs')->cascadeOnDelete();
            $t->foreignId('episode_id')->nullable()->constrained('tv_episodes')->nullOnDelete();
            $t->foreignId('category_id')->nullable()->constrained('tv_categories')->nullOnDelete();
            $t->string('title', 120)->nullable();
            $t->string('description', 400)->nullable();
            $t->boolean('cancelled')->default(false);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('tv_banners', function (Blueprint $t) {
            $t->id();
            $t->string('title', 120);
            $t->string('subtitle', 240)->nullable();
            $t->string('image_path', 200)->nullable();
            $t->foreignId('program_id')->nullable()->constrained('tv_programs')->cascadeOnDelete();
            $t->dateTime('starts_at')->nullable();
            $t->dateTime('ends_at')->nullable();
            $t->boolean('active')->default(true);
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
        });

        Schema::create('tv_blocks', function (Blueprint $t) {
            $t->id();
            $t->string('type', 12);                                  // hero, live, featured, category, popular, recent
            $t->string('title', 80);
            $t->foreignId('category_id')->nullable()->constrained('tv_categories')->cascadeOnDelete();
            $t->unsignedSmallInteger('items')->default(12);
            $t->unsignedSmallInteger('position')->default(0);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        // Audiência: só somas por dia, sem visitante. 0 = não se aplica (chave única não aceita nulo no PostgreSQL).
        Schema::create('tv_metrics', function (Blueprint $t) {
            $t->id();
            $t->date('day');
            $t->unsignedBigInteger('program_id')->default(0);
            $t->unsignedBigInteger('episode_id')->default(0);
            $t->unsignedBigInteger('stream_id')->default(0);
            $t->string('device', 10);                                // tv, desktop, tablet, phone
            $t->unsignedInteger('plays')->default(0);
            $t->unsignedInteger('views')->default(0);
            $t->unsignedInteger('completes')->default(0);
            $t->unsignedBigInteger('seconds')->default(0);
            $t->unique(['day', 'program_id', 'episode_id', 'stream_id', 'device'], 'tv_metrics_day_unique');
            $t->index(['program_id', 'day']);
        });
        Schema::create('tv_visits', function (Blueprint $t) {
            $t->id();
            $t->date('day');
            $t->unsignedBigInteger('category_id')->default(0);       // 0 = visita ao site
            $t->string('device', 10);
            $t->unsignedInteger('visits')->default(0);
            $t->unique(['day', 'category_id', 'device']);
        });

        // Minha TV de quem entrou com a conta. Sem conta, fica só no aparelho.
        Schema::create('tv_history', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('episode_id')->constrained('tv_episodes')->cascadeOnDelete();
            $t->unsignedInteger('position_seconds')->default(0);
            $t->unsignedInteger('duration_seconds')->nullable();
            $t->dateTime('watched_at');
            $t->unique(['user_id', 'episode_id']);
        });
        Schema::create('tv_watchlist', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('program_id')->constrained('tv_programs')->cascadeOnDelete();
            $t->dateTime('created_at')->nullable();
            $t->unique(['user_id', 'program_id']);
        });

        Schema::create('tv_reports', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 8);                                   // report, removal
            $t->string('reason', 20);
            $t->text('note')->nullable();                            // criptografados: podem trazer dados de quem escreve
            $t->text('contact')->nullable();
            $t->foreignId('program_id')->nullable()->constrained('tv_programs')->nullOnDelete();
            $t->foreignId('episode_id')->nullable()->constrained('tv_episodes')->nullOnDelete();
            $t->foreignId('stream_id')->nullable()->constrained('tv_streams')->nullOnDelete();
            $t->string('snapshot', 400);
            $t->string('status', 10)->default('open');               // open, accepted, dismissed
            $t->string('decision_note', 400)->nullable();
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('decided_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'id']);
        });

        Schema::create('tv_settings', function (Blueprint $t) {
            $t->string('key', 40)->primary();
            $t->json('value');
            $t->timestamps();
        });

        $this->seedStructure();
        ForeignKeyIndexer::run(self::TABLES);
    }

    /** Canais, categorias e blocos do início pedidos na especificação. Tudo editável no painel. */
    private function seedStructure(): void
    {
        $now = ['created_at' => now(), 'updated_at' => now()];
        $ids = [];
        $p = 0;
        foreach (self::CHANNELS as $slug => [$name, $icon, $about, $children]) {
            $ids[$slug] = DB::table('tv_categories')->insertGetId(['slug' => $slug, 'name' => $name, 'icon' => $icon, 'description' => $about, 'position' => ++$p] + $now);
            foreach ($children as $i => $c) {
                $sub = DB::table('tv_categories')->insertGetId(['parent_id' => $ids[$slug], 'slug' => $slug.'-'.Str::slug($c), 'name' => $c, 'icon' => $icon, 'position' => $i + 1] + $now);
                $ids["{$slug}/{$c}"] = $sub;
            }
        }
        $blocks = [['hero', 'Destaque principal', null], ['live', 'Ao vivo', null], ['featured', 'Em destaque', null], ['recent', 'Adicionados recentemente', null], ['category', 'Shows e apresentações', $ids['cultura/Shows']],
            ['category', 'Programação cultural', $ids['cultura']], ['category', 'Notícias da região', $ids['noticiarios']], ['category', 'Lazer', $ids['lazer']], ['category', 'Turismo regional', $ids['turismo']],
            ['category', 'Gastronomia', $ids['gastronomia']], ['category', 'Moda', $ids['moda']], ['popular', 'Mais assistidos', null]];
        foreach ($blocks as $i => [$type, $title, $cat]) {
            DB::table('tv_blocks')->insert(['type' => $type, 'title' => $title, 'category_id' => $cat, 'position' => $i + 1] + $now);
        }
        if (Schema::hasTable('advertising_placements') && ! DB::table('advertising_placements')->where('key', 'tv_banner')->exists()) {
            DB::table('advertising_placements')->insert(['key' => 'tv_banner', 'name' => 'TV: banner patrocinado (início e páginas dos programas)'] + $now);
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::TABLES) as $t) {
            Schema::dropIfExists($t);
        }
        if (Schema::hasTable('advertising_placements')) {
            DB::table('advertising_placements')->where('key', 'tv_banner')->delete();
        }
    }
};
