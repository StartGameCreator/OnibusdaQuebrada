<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cursos da Quebrada (ADR-053): cursos já gravados no YouTube/Facebook, organizados em aulas e
 * incorporados por iframe. Guarda só provedor + referência (nunca o HTML colado).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courses', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 140)->unique();
            $t->string('title', 160);
            $t->string('subtitle', 220)->nullable();
            $t->text('description')->nullable();
            $t->string('area_slug', 80)->nullable();        // área do Profissionais (pro_categories raiz)
            $t->string('level', 12)->default('beginner');   // beginner | intermediate | advanced
            $t->string('instructor', 120)->nullable();
            $t->string('status', 10)->default('draft');     // draft | published | archived
            $t->boolean('featured')->default(false);
            $t->integer('sort')->default(0);
            $t->unsignedInteger('views')->default(0);
            $t->timestamp('published_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['status', 'featured', 'sort']);
            $t->index('area_slug');
        });

        Schema::create('course_lessons', function (Blueprint $t) {
            $t->id();
            $t->foreignId('course_id')->constrained()->cascadeOnDelete();
            $t->string('module', 120)->nullable();          // agrupa aulas (Módulo 1…)
            $t->string('title', 160);
            $t->string('description', 1500)->nullable();
            $t->string('provider', 20);                     // youtube | youtube_playlist | facebook
            $t->string('ref', 300);                         // id do vídeo/playlist ou URL canônica do Facebook
            $t->unsignedSmallInteger('duration_minutes')->nullable();
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
            $t->index(['course_id', 'position']);
        });

        Schema::create('course_progress', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('course_id')->constrained()->cascadeOnDelete();
            $t->foreignId('course_lesson_id')->constrained()->cascadeOnDelete();
            $t->timestamp('completed_at');
            $t->unique(['user_id', 'course_lesson_id']);
            $t->index(['user_id', 'course_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_progress');
        Schema::dropIfExists('course_lessons');
        Schema::dropIfExists('courses');
    }
};
