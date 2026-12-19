<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Integração com o AzuraCast (motor da rádio, rodando em containers próprios)
        Schema::table('radio_stations', function (Blueprint $table) {
            $table->string('azuracast_base_url', 500)->nullable()->after('nowplaying_api_url'); // ex.: https://azuracast.daquebrada.app.br
            $table->string('azuracast_station', 60)->nullable()->after('azuracast_base_url');    // ID numérico ou "short code" da estação
            $table->text('azuracast_api_key')->nullable()->after('azuracast_station');          // criptografado (cast encrypted)
            $table->boolean('auto_recover')->default(true)->after('azuracast_api_key');        // reinicia a estação se ficar fora do ar
            $table->string('health_status', 20)->default('unknown')->after('auto_recover');    // unknown, online, offline, unreachable
            $table->timestamp('health_checked_at')->nullable()->after('health_status');
            $table->timestamp('offline_since')->nullable()->after('health_checked_at');
            $table->timestamp('last_recovery_at')->nullable()->after('offline_since');
            $table->string('public_site_url', 255)->nullable()->after('last_recovery_at');      // https://radio.daquebrada.app.br
        });

        Schema::create('radio_health_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('radio_station_id')->constrained()->cascadeOnDelete();
            $table->string('event', 30); // offline, online, unreachable, recovery_requested, recovery_failed, manual_action
            $table->string('detail', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['radio_station_id', 'created_at']);
        });

        // Salas de bate-papo públicas do site da rádio (sem mensagens privadas, por segurança de público jovem)
        Schema::create('radio_chat_rooms', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique();
            $table->string('name', 80);
            $table->string('description', 255)->nullable();
            $table->string('emoji', 16)->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_locked')->default(false);              // só moderadores escrevem
            $table->unsignedSmallInteger('slow_mode_seconds')->default(5);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('radio_chat_profiles', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('nickname', 24)->unique();                   // apelido público (o nome real nunca aparece)
            $table->string('color', 7)->default('#FFD500');
            $table->timestamp('rules_accepted_at')->nullable();
            $table->timestamp('age_confirmed_at')->nullable();          // declarou ter a idade mínima (não guardamos a data de nascimento)
            $table->timestamp('muted_until')->nullable();
            $table->timestamp('banned_at')->nullable();
            $table->string('ban_reason', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('radio_chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('radio_chat_room_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reply_to_id')->nullable()->constrained('radio_chat_messages')->nullOnDelete();
            $table->string('body', 500);
            $table->boolean('is_hidden')->default(false);
            $table->string('hidden_reason', 40)->nullable();            // reports, moderator, filter
            $table->foreignId('hidden_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['radio_chat_room_id', 'id']);
        });

        Schema::create('radio_chat_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('radio_chat_message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reporter_id')->constrained('users')->cascadeOnDelete();
            $table->string('reason', 30);
            $table->string('details', 300)->nullable();
            $table->string('status', 15)->default('open'); // open, actioned, dismissed
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['radio_chat_message_id', 'reporter_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('radio_chat_reports');
        Schema::dropIfExists('radio_chat_messages');
        Schema::dropIfExists('radio_chat_profiles');
        Schema::dropIfExists('radio_chat_rooms');
        Schema::dropIfExists('radio_health_events');
        Schema::table('radio_stations', function (Blueprint $table) {
            $table->dropColumn(['azuracast_base_url', 'azuracast_station', 'azuracast_api_key', 'auto_recover', 'health_status', 'health_checked_at', 'offline_since', 'last_recovery_at', 'public_site_url']);
        });
    }
};
