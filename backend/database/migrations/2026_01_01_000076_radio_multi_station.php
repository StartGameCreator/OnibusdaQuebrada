<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Rádios por cidade: cada estação tem um endereço curto (slug) e pode ser ligada a um
 * município do IBGE. Uma delas é a padrão (a que toca quando o ouvinte não escolheu).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('radio_stations', function (Blueprint $t) {
            $t->string('slug', 80)->nullable()->after('name');
            $t->foreignId('municipality_id')->nullable()->after('slug')->constrained('municipalities')->nullOnDelete();
            $t->boolean('is_default')->default(false)->after('is_active');
            $t->unsignedSmallInteger('sort')->default(0)->after('is_default');
        });

        $used = [];
        foreach (DB::table('radio_stations')->orderBy('id')->get(['id', 'name']) as $i => $row) {
            $base = Str::slug((string) $row->name) ?: 'radio';
            $slug = $base;
            for ($n = 2; in_array($slug, $used, true); $n++) {
                $slug = $base.'-'.$n;
            }
            $used[] = $slug;
            DB::table('radio_stations')->where('id', $row->id)->update(['slug' => $slug, 'is_default' => $i === 0]);
        }

        Schema::table('radio_stations', function (Blueprint $t) {
            $t->unique('slug');
            $t->index('municipality_id');
        });
    }

    public function down(): void
    {
        Schema::table('radio_stations', function (Blueprint $t) {
            $t->dropUnique(['slug']);
            $t->dropIndex(['municipality_id']);
            $t->dropConstrainedForeignId('municipality_id');
            $t->dropColumn(['slug', 'is_default', 'sort']);
        });
    }
};
