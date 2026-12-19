<?php

use App\Support\Database\ForeignKeyIndexer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ERP (ADR-085): chamados de suporte das marcenarias para a plataforma (seção 42). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mc_support_tickets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('code', 16)->nullable();                     // SP-000001
            $t->string('category', 16);                             // McCatalog::SUPPORT_CATEGORIES
            $t->string('subject', 160);
            $t->string('status', 12)->default('open');              // open | answered | waiting | closed
            $t->string('priority', 8)->default('normal');           // low | normal | high
            $t->timestamp('last_message_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'last_message_at']);
        });
        Schema::create('mc_support_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained('mc_support_tickets')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->boolean('from_platform')->default(false);
            $t->string('body', 4000);
            $t->timestamp('created_at');
        });
        ForeignKeyIndexer::run(['mc_support_tickets', 'mc_support_messages']);
    }

    public function down(): void
    {
        Schema::dropIfExists('mc_support_messages');
        Schema::dropIfExists('mc_support_tickets');
    }
};
