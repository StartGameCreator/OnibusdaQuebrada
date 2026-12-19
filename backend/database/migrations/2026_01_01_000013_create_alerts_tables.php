<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Regras da empresa: ao detectar chegada/saída em terminal, avisar o motorista e/ou a central
        Schema::create('company_alert_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('event', 20); // arrival, departure
            $table->foreignId('terminal_id')->nullable()->constrained()->cascadeOnDelete(); // null = qualquer terminal
            $table->foreignId('transit_line_id')->nullable()->constrained()->cascadeOnDelete(); // null = qualquer linha
            $table->string('message', 500); // aceita {prefixo} {linha} {destino} {terminal} {hora}
            $table->boolean('notify_driver')->default(true);
            $table->boolean('notify_company')->default(false);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('triggered_count')->default(0);
            $table->timestamp('last_triggered_at')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'event', 'is_active']);
        });

        // Alertas do passageiro (anônimo): "me avise quando o ônibus para X sair/chegar no terminal T"
        Schema::create('passenger_alerts', function (Blueprint $table) {
            $table->id();
            $table->char('device_hash', 64)->index();
            $table->foreignId('terminal_id')->constrained()->cascadeOnDelete();
            $table->string('event', 20); // arrival, departure
            $table->foreignId('transit_line_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('destination', 255)->nullable();
            $table->boolean('repeat')->default(false); // false = avisa uma vez e desativa
            $table->timestamp('active_until');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('triggered_count')->default(0);
            $table->timestamp('last_triggered_at')->nullable();
            $table->timestamps();
            $table->index(['terminal_id', 'event', 'is_active', 'active_until'], 'passenger_alerts_match');
        });

        // Assinaturas Web Push (opcional; exige chaves VAPID)
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->char('device_hash', 64)->nullable()->index();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('endpoint', 500)->unique();
            $table->string('public_key', 255);
            $table->string('auth_token', 255);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        // Caixa de notificações exibida dentro do app (funciona mesmo sem Web Push)
        Schema::create('app_notifications', function (Blueprint $table) {
            $table->id();
            $table->char('device_hash', 64)->nullable()->index(); // passageiro anônimo
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete(); // central da empresa
            $table->string('type', 40);
            $table->string('title', 160);
            $table->string('body', 500);
            $table->json('data')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'read_at']);
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->boolean('is_automatic')->default(false)->after('is_quick_reply');
        });
    }

    public function down(): void
    {
        Schema::table('messages', fn (Blueprint $table) => $table->dropColumn('is_automatic'));
        Schema::dropIfExists('app_notifications');
        Schema::dropIfExists('push_subscriptions');
        Schema::dropIfExists('passenger_alerts');
        Schema::dropIfExists('company_alert_rules');
    }
};
