<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agenda dos Antigos (ADR-038): feed de eventos de carros e motos antigos dentro do Carangos.
 * Organizador divulga, a moderação aprova, o público confirma presença ("Vou") e recebe as
 * atualizações (mudança de local, adiamento, cancelamento) pelo canal privado do usuário.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('car_events', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 140);
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();   // quem divulgou
            $table->string('kind', 12);                                     // meetup | exhibition | ride | fair | contest | other
            $table->string('title', 120);
            $table->string('summary', 280);
            $table->text('body');
            $table->json('themes')->nullable();                             // lista fechada: carros, motos, fuscas, opala, américa, kombi…
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->string('venue', 120);                                   // nome do lugar (público)
            $table->string('address', 160)->nullable();                     // evento é público: endereço aparece
            $table->foreignId('municipality_id')->constrained();
            $table->foreignId('administrative_region_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->boolean('free')->default(true);
            $table->string('entry_info', 120)->nullable();                  // texto do organizador: "R$ 10 / expositor grátis"
            $table->boolean('exhibitors_welcome')->default(true);           // aceita expor o seu antigo
            $table->string('organizer', 80);
            $table->string('organizer_url', 255)->nullable();               // perfil/site oficial (https)
            $table->string('status', 10)->default('pending');               // pending | published | rejected | cancelled
            $table->string('rejection_reason', 255)->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('featured_until')->nullable();                // destaque (definido no painel)
            $table->unsignedBigInteger('cover_photo_id')->nullable();
            $table->unsignedInteger('going_count')->default(0);
            $table->unsignedInteger('views')->default(0);
            $table->timestamps();
            $table->index(['status', 'starts_at']);
            $table->index(['status', 'municipality_id', 'starts_at']);
            $table->index('user_id');
        });

        Schema::create('car_event_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('car_event_id')->constrained()->cascadeOnDelete();
            $table->uuid('uuid')->unique();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('status', 12)->default('processing');
            $table->string('tmp_path')->nullable();
            $table->json('widths')->nullable();
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->unsignedInteger('original_bytes')->nullable();
            $table->unsignedInteger('webp_bytes')->nullable();
            $table->text('placeholder')->nullable();
            $table->string('error', 255)->nullable();
            $table->timestamps();
        });

        // Atualizações do organizador: entram no feed e avisam quem marcou "Vou"
        Schema::create('car_event_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('car_event_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10)->default('info');                    // info | changed | cancelled
            $table->string('body', 1000);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['car_event_id', 'created_at']);
        });

        Schema::create('car_event_rsvps', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('car_event_id')->constrained()->cascadeOnDelete();
            $table->boolean('exhibiting')->default(false);                  // vai levar o antigo para expor
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['user_id', 'car_event_id']);
        });

        Schema::create('car_event_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('car_event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reason', 20);
            $table->string('details', 500)->nullable();
            $table->string('status', 10)->default('open');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('car_event_reports');
        Schema::dropIfExists('car_event_rsvps');
        Schema::dropIfExists('car_event_updates');
        Schema::dropIfExists('car_event_photos');
        Schema::dropIfExists('car_events');
    }
};
