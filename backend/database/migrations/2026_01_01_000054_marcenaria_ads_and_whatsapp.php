<?php

use App\Support\Database\ForeignKeyIndexer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marceneiros (ADR-069): espaços de publicidade no site do Marceneiros (sistema de anúncios do ecossistema)
 * e preparação do WhatsApp — consentimento por pessoa e fila de envio (sem provedor ligado).
 */
return new class extends Migration
{
    private const PLACEMENTS = [
        'marceneiro_banner' => 'Marceneiros: banner patrocinado (busca e projetos prontos)',
        'marceneiro_fornecedores' => 'Marceneiros: fornecedores patrocinados no painel da marcenaria',
    ];

    public function up(): void
    {
        if (Schema::hasTable('advertising_placements')) {
            foreach (self::PLACEMENTS as $key => $name) {
                if (! DB::table('advertising_placements')->where('key', $key)->exists()) {
                    DB::table('advertising_placements')->insert(['key' => $key, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        }

        Schema::create('mc_notification_prefs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $t->boolean('whatsapp_opt_in')->default(false);
            $t->text('whatsapp_phone')->nullable();                 // criptografado, E.164
            $t->timestamp('whatsapp_opt_in_at')->nullable();        // prova do consentimento (LGPD)
            $t->timestamp('whatsapp_opt_out_at')->nullable();
            $t->json('events')->nullable();                         // eventos escolhidos; nulo = todos os disponíveis
            $t->timestamps();
        });

        Schema::create('mc_whatsapp_outbox', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('event', 40);
            $t->string('template', 80);
            $t->json('params')->nullable();
            $t->string('status', 10)->default('queued');            // queued | sent | failed
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->string('provider', 20)->nullable();
            $t->string('provider_message_id', 120)->nullable();
            $t->string('error', 300)->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'id']);
        });

        ForeignKeyIndexer::run(['mc_notification_prefs', 'mc_whatsapp_outbox']);
    }

    public function down(): void
    {
        Schema::dropIfExists('mc_whatsapp_outbox');
        Schema::dropIfExists('mc_notification_prefs');
        if (Schema::hasTable('advertising_placements')) {
            DB::table('advertising_placements')->whereIn('key', array_keys(self::PLACEMENTS))->delete();
        }
    }
};
