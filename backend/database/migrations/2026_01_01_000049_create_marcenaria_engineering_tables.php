<?php

use App\Support\Database\ForeignKeyIndexer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marceneiros da Quebrada (ADR-063) — modelagem das fases 2 e 3: catálogo de materiais e ferragens,
 * biblioteca paramétrica, projetos versionados, peças, plano de corte, montagem, documentos e IA.
 * Medidas em milímetros (inteiros); áreas em mm²; dinheiro em centavos.
 * Todo requisito vindo da IA guarda origem, confiança e situação de validação (seção 6 do prompt).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mc_suppliers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('owner_user_id')->constrained('users');
            $t->string('kind', 20);                           // chapas | ferragens | maquinas | ferramentas | acessorios | corte | cnc | fitas | transporte
            $t->string('slug', 80)->unique();
            $t->string('name', 120);
            $t->text('document')->nullable();                 // criptografado
            $t->string('document_masked', 24)->nullable();
            $t->string('about', 1000)->nullable();
            $t->foreignId('municipality_id')->nullable()->constrained();
            $t->json('coverage')->nullable();                 // UFs/municípios atendidos
            $t->string('status', 12)->default('pending');     // pending | active | suspended
            $t->decimal('rating_avg', 3, 2)->default(0);
            $t->unsignedInteger('rating_count')->default(0);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('mc_material_colors', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40)->unique();
            $t->string('name', 80);
            $t->string('family', 20);                         // branco | preto | cinza | carvalho | freijo | nogueira | amadeirado | colorido
            $t->string('finish', 12);                         // fosco | brilho | texturizado | acetinado
            $t->string('hex', 7)->nullable();
            $t->string('manufacturer', 80)->nullable();
            $t->unsignedBigInteger('texture_media_id')->nullable();
            $t->boolean('active')->default(true);
        });

        // Catálogo central (workshop_id nulo) + itens próprios de cada marcenaria
        Schema::create('mc_materials', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->nullable()->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('sku', 60);
            $t->string('manufacturer', 80)->nullable();
            $t->string('name', 160);
            $t->string('category', 16);                       // mdf | mdp | compensado | macica | osb | hdf | laminado | vidro | espelho | perfil | fita | revestimento
            $t->foreignId('color_id')->nullable()->constrained('mc_material_colors')->nullOnDelete();
            $t->string('texture', 60)->nullable();
            $t->unsignedBigInteger('photo_media_id')->nullable();
            $t->unsignedSmallInteger('thickness_mm')->nullable();
            $t->unsignedInteger('sheet_length_mm')->nullable();
            $t->unsignedInteger('sheet_width_mm')->nullable();
            $t->decimal('weight_kg_m2', 8, 3)->nullable();
            $t->string('grain', 8)->default('none');          // none | length | width
            $t->string('sale_unit', 6)->default('sheet');     // sheet | m2 | m | unit
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['workshop_id', 'sku']);
            $t->index(['category', 'active']);
        });

        Schema::create('mc_material_prices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('material_id')->constrained('mc_materials')->cascadeOnDelete();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('supplier_id')->nullable()->constrained('mc_suppliers')->nullOnDelete();
            $t->unsignedInteger('price_sheet_cents')->nullable();
            $t->unsignedInteger('price_m2_cents')->nullable();
            $t->unsignedInteger('price_m_cents')->nullable();
            $t->boolean('available')->default(true);
            $t->decimal('stock_qty', 12, 3)->nullable();
            $t->timestamp('price_updated_at')->nullable();
            $t->timestamps();
            $t->unique(['material_id', 'workshop_id', 'supplier_id']);
        });

        Schema::create('mc_hardware', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->nullable()->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('sku', 60);
            $t->string('manufacturer', 80)->nullable();
            $t->string('model', 80)->nullable();
            $t->string('category', 20);                       // dobradica | corredica | puxador | parafuso | cavilha | minifix | confirmat | cantoneira | suporte_prateleira | pe_nivelador | trilho | pistao | cola | adesivo | acessorio | led
            $t->string('name', 160);
            $t->json('dimensions')->nullable();               // mm
            $t->decimal('load_capacity_kg', 8, 2)->nullable();
            $t->json('installation')->nullable();             // especificação de instalação do fabricante (furação, recuos)
            $t->json('compatibility')->nullable();            // espessuras/materiais compatíveis
            $t->unsignedInteger('unit_price_cents')->nullable();
            $t->foreignId('supplier_id')->nullable()->constrained('mc_suppliers')->nullOnDelete();
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['workshop_id', 'sku']);
        });

        // Regras de aplicação da ferragem (quantidade por altura de porta, espaçamento, furação) — por modelo, sem fórmula universal
        Schema::create('mc_hardware_rules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hardware_id')->constrained('mc_hardware')->cascadeOnDelete();
            $t->string('rule_type', 20);                      // quantity | spacing | drilling | limit | compatibility
            $t->json('params');
            $t->string('source', 200)->nullable();            // catálogo/manual do fabricante usado
            $t->timestamps();
        });

        Schema::create('mc_furniture_templates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->nullable()->constrained('mc_workshops')->cascadeOnDelete(); // nulo = biblioteca central
            $t->string('slug', 60);
            $t->string('name', 120);
            $t->string('category', 30);                       // cozinha | aereo | balcao | guarda_roupa | closet | painel_tv | rack | escrivaninha | mesa | bancada | estante | nicho | criado_mudo | comoda | sapateira | gabinete_banheiro | comercial | escritorio | lavanderia | personalizado
            $t->string('description', 600)->nullable();
            $t->string('engine_key', 60);                     // classe do módulo paramétrico
            $t->json('parameters');                           // esquema: nome, tipo, unidade, mín, máx, padrão
            $t->json('defaults')->nullable();
            $t->unsignedSmallInteger('rules_version')->default(1);
            $t->boolean('is_public')->default(true);
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['workshop_id', 'slug']);
        });

        Schema::create('mc_parametric_rules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('template_id')->nullable()->constrained('mc_furniture_templates')->cascadeOnDelete();
            $t->foreignId('workshop_id')->nullable()->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('key', 60);                            // ex.: folga_porta, recuo_fundo, sobreposicao
            $t->string('name', 120);
            $t->json('params');
            $t->unsignedSmallInteger('version')->default(1);
            $t->timestamps();
        });

        Schema::create('mc_projects', function (Blueprint $t) {
            $t->id();
            $t->string('code', 14)->unique();
            $t->foreignId('customer_user_id')->constrained('users');
            $t->foreignId('workshop_id')->nullable()->constrained('mc_workshops')->nullOnDelete();
            $t->foreignId('template_id')->nullable()->constrained('mc_furniture_templates')->nullOnDelete();
            $t->string('title', 120);
            $t->string('category', 30)->nullable();
            $t->string('status', 24)->default('draft');      // draft | awaiting_info | preliminary | awaiting_validation | quote_sent | awaiting_approval | awaiting_payment | payment_approved | in_production | finishing | ready_for_delivery | in_transit | assembling | completed | cancelled
            $t->unsignedBigInteger('current_version_id')->nullable();
            $t->text('narrative')->nullable();
            $t->json('environment')->nullable();              // medidas do ambiente informadas (mm) com origem
            $t->boolean('is_preliminary')->default(true);     // sempre "preliminar" até a validação técnica
            $t->timestamp('technical_validated_at')->nullable();
            $t->foreignId('validated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->json('validation_checklist')->nullable();     // medidas reais, interferências, carga, fixação
            $t->string('commercial_mode', 12)->nullable();    // project_only | kit | full
            $t->timestamps();
            $t->softDeletes();
            $t->index(['customer_user_id', 'status']);
            $t->index(['workshop_id', 'status']);
        });

        Schema::create('mc_project_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained('mc_projects')->cascadeOnDelete();
            $t->unsignedInteger('number');
            $t->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('source', 12);                         // ai | editor | engineer | import
            $t->json('snapshot');                             // estado paramétrico completo (entrada do motor)
            $t->string('engine_version', 20)->nullable();
            $t->string('geometry_hash', 64)->nullable();
            $t->string('notes', 500)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['project_id', 'number']);
        });

        Schema::create('mc_project_requirements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_version_id')->constrained('mc_project_versions')->cascadeOnDelete();
            $t->string('key', 60);                            // furniture_type, wall_width, doors, drawers, finish…
            $t->json('value');
            $t->string('unit', 8)->nullable();
            $t->string('origin', 16);                         // customer_text | voice | photo | sketch | floor_plan | pdf | ai_inferred | engineer | default
            $t->decimal('confidence', 4, 3)->nullable();      // 0 a 1
            $t->string('validation', 10)->default('pending'); // pending | confirmed | rejected
            $t->string('notes', 300)->nullable();
        });

        Schema::create('mc_project_dimensions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_version_id')->constrained('mc_project_versions')->cascadeOnDelete();
            $t->string('key', 40);                            // overall_width, overall_height, overall_depth, wall_width…
            $t->unsignedInteger('value_mm');
            $t->string('origin', 16);
            $t->decimal('confidence', 4, 3)->nullable();
            $t->string('validation', 10)->default('pending');
        });

        Schema::create('mc_project_modules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_version_id')->constrained('mc_project_versions')->cascadeOnDelete();
            $t->foreignId('parent_module_id')->nullable()->constrained('mc_project_modules')->cascadeOnDelete();
            $t->foreignId('template_id')->nullable()->constrained('mc_furniture_templates')->nullOnDelete();
            $t->string('label', 80);
            $t->integer('x_mm')->default(0);
            $t->integer('y_mm')->default(0);
            $t->integer('z_mm')->default(0);
            $t->unsignedInteger('width_mm');
            $t->unsignedInteger('height_mm');
            $t->unsignedInteger('depth_mm');
            $t->json('params')->nullable();
        });

        Schema::create('mc_project_components', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_version_id')->constrained('mc_project_versions')->cascadeOnDelete();
            $t->foreignId('module_id')->nullable()->constrained('mc_project_modules')->cascadeOnDelete();
            $t->string('code', 12);                           // P01, P02… (etiqueta)
            $t->string('name', 80);
            $t->string('role', 20);                           // side | base | top | divider | shelf | door | drawer_front | drawer_side | drawer_back | drawer_bottom | back | rail | kick | niche | panel
            $t->unsignedInteger('length_mm');                 // no sentido do veio quando houver
            $t->unsignedInteger('width_mm');
            $t->unsignedSmallInteger('thickness_mm');
            $t->foreignId('material_id')->nullable()->constrained('mc_materials')->nullOnDelete();
            $t->foreignId('color_id')->nullable()->constrained('mc_material_colors')->nullOnDelete();
            $t->string('grain', 8)->default('none');
            $t->json('edge_banding')->nullable();             // {l1,l2,w1,w2: espessura/material}
            $t->unsignedSmallInteger('quantity')->default(1);
            $t->json('placement')->nullable();                // posição e rotação no módulo (mm/graus)
            $t->json('drilling')->nullable();                 // furações calculadas a partir das ferragens
            $t->unique(['project_version_id', 'code']);
        });

        Schema::create('mc_project_materials', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_version_id')->constrained('mc_project_versions')->cascadeOnDelete();
            $t->foreignId('material_id')->constrained('mc_materials');
            $t->foreignId('color_id')->nullable()->constrained('mc_material_colors')->nullOnDelete();
            $t->string('usage', 12);                          // carcass | doors | fronts | top | back | edge | detail
            $t->decimal('quantity', 12, 3);
            $t->string('unit', 6);
            $t->unsignedInteger('unit_price_cents')->nullable();
            $t->unsignedBigInteger('total_cents')->nullable();
        });

        Schema::create('mc_project_hardware', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_version_id')->constrained('mc_project_versions')->cascadeOnDelete();
            $t->foreignId('hardware_id')->constrained('mc_hardware');
            $t->foreignId('component_id')->nullable()->constrained('mc_project_components')->cascadeOnDelete();
            $t->unsignedInteger('quantity');
            $t->string('rule_ref', 80)->nullable();           // regra que gerou a quantidade
            $t->unsignedInteger('unit_price_cents')->nullable();
            $t->unsignedBigInteger('total_cents')->nullable();
        });

        // Grafo de montagem: ligações reais entre peças (base para o manual)
        Schema::create('mc_project_assemblies', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_version_id')->constrained('mc_project_versions')->cascadeOnDelete();
            $t->foreignId('component_a_id')->constrained('mc_project_components')->cascadeOnDelete();
            $t->foreignId('component_b_id')->constrained('mc_project_components')->cascadeOnDelete();
            $t->string('joint', 16);                          // minifix | cavilha | confirmat | parafuso | cola | dobradica | corredica | encaixe
            $t->foreignId('hardware_id')->nullable()->constrained('mc_hardware')->nullOnDelete();
            $t->unsignedSmallInteger('quantity')->default(1);
            $t->json('points')->nullable();                   // pontos de fixação (mm)
        });

        Schema::create('mc_cutting_plans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->nullable()->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('project_version_id')->nullable()->constrained('mc_project_versions')->cascadeOnDelete();
            $t->string('algorithm', 20);                      // maxrects | guillotine | shelf
            $t->unsignedSmallInteger('kerf_mm')->default(4);
            $t->unsignedSmallInteger('trim_mm')->default(10);
            $t->json('settings')->nullable();                 // rotação, máquina, sequência
            $t->unsignedInteger('sheets_count')->default(0);
            $t->unsignedBigInteger('used_area_mm2')->default(0);
            $t->unsignedBigInteger('waste_area_mm2')->default(0);
            $t->decimal('utilization', 5, 2)->default(0);
            $t->string('status', 10)->default('draft');       // draft | final
            $t->timestamps();
        });

        Schema::create('mc_material_offcuts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('material_id')->constrained('mc_materials');
            $t->foreignId('color_id')->nullable()->constrained('mc_material_colors')->nullOnDelete();
            $t->unsignedInteger('length_mm');
            $t->unsignedInteger('width_mm');
            $t->unsignedSmallInteger('thickness_mm');
            $t->foreignId('source_plan_id')->nullable()->constrained('mc_cutting_plans')->nullOnDelete();
            $t->string('status', 10)->default('available');   // available | reserved | used | discarded
            $t->string('location', 60)->nullable();
            $t->timestamps();
        });

        Schema::create('mc_cutting_sheets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cutting_plan_id')->constrained('mc_cutting_plans')->cascadeOnDelete();
            $t->foreignId('material_id')->constrained('mc_materials');
            $t->foreignId('color_id')->nullable()->constrained('mc_material_colors')->nullOnDelete();
            $t->foreignId('offcut_id')->nullable()->constrained('mc_material_offcuts')->nullOnDelete();
            $t->unsignedSmallInteger('index');
            $t->unsignedInteger('length_mm');
            $t->unsignedInteger('width_mm');
            $t->unsignedBigInteger('used_area_mm2');
            $t->unsignedBigInteger('waste_area_mm2');
            $t->json('cut_sequence')->nullable();
            $t->json('leftovers')->nullable();                // sobras reaproveitáveis desta chapa
        });

        Schema::create('mc_cutting_pieces', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cutting_sheet_id')->constrained('mc_cutting_sheets')->cascadeOnDelete();
            $t->foreignId('component_id')->nullable()->constrained('mc_project_components')->nullOnDelete();
            $t->string('code', 16);
            $t->unsignedInteger('x_mm');
            $t->unsignedInteger('y_mm');
            $t->unsignedInteger('length_mm');
            $t->unsignedInteger('width_mm');
            $t->boolean('rotated')->default(false);
            $t->timestamp('label_printed_at')->nullable();
        });

        Schema::create('mc_assembly_steps', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_version_id')->constrained('mc_project_versions')->cascadeOnDelete();
            $t->unsignedSmallInteger('number');
            $t->string('title', 120);
            $t->text('description');
            $t->json('component_ids');
            $t->json('hardware')->nullable();
            $t->json('tools')->nullable();
            $t->json('depends_on')->nullable();
            $t->json('illustration')->nullable();             // vista explodida gerada da geometria
            $t->unique(['project_version_id', 'number']);
        });

        Schema::create('mc_technical_documents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained('mc_projects')->cascadeOnDelete();
            $t->foreignId('project_version_id')->nullable()->constrained('mc_project_versions')->nullOnDelete();
            $t->string('kind', 20);                           // assembly_manual | cutting_plan | labels | bom | quote | drawing
            $t->unsignedSmallInteger('version')->default(1);
            $t->string('status', 10)->default('draft');       // draft | approved | released
            $t->string('path')->nullable();                   // disco privado
            $t->string('checksum', 64)->nullable();
            $t->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->timestamps();
        });

        // IA: chamadas e consumo (custo e créditos por marcenaria/usuário)
        Schema::create('mc_ai_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('workshop_id')->nullable()->constrained('mc_workshops')->nullOnDelete();
            $t->foreignId('project_id')->nullable()->constrained('mc_projects')->nullOnDelete();
            $t->string('purpose', 20);                        // interpret | clarify | image_read | voice | plan_read
            $t->string('provider', 20);
            $t->string('model', 60);
            $t->unsignedInteger('input_tokens')->default(0);
            $t->unsignedInteger('output_tokens')->default(0);
            $t->unsignedBigInteger('cost_micros')->default(0); // custo em milionésimos de real
            $t->string('status', 10)->default('ok');
            $t->string('error', 300)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['workshop_id', 'created_at']);
        });

        Schema::create('mc_ai_usage', function (Blueprint $t) {
            $t->id();
            $t->string('owner_type', 10);                     // user | workshop
            $t->unsignedBigInteger('owner_id');
            $t->string('period', 7);                          // AAAA-MM
            $t->unsignedInteger('credits_included')->default(0);
            $t->unsignedInteger('credits_bought')->default(0);
            $t->unsignedInteger('credits_used')->default(0);
            $t->unsignedBigInteger('cost_micros')->default(0);
            $t->timestamps();
            $t->unique(['owner_type', 'owner_id', 'period']);
        });

        ForeignKeyIndexer::run(['mc_suppliers', 'mc_materials', 'mc_material_prices', 'mc_hardware', 'mc_hardware_rules', 'mc_furniture_templates', 'mc_parametric_rules',
            'mc_projects', 'mc_project_versions', 'mc_project_requirements', 'mc_project_dimensions', 'mc_project_modules', 'mc_project_components', 'mc_project_materials',
            'mc_project_hardware', 'mc_project_assemblies', 'mc_cutting_plans', 'mc_material_offcuts', 'mc_cutting_sheets', 'mc_cutting_pieces', 'mc_assembly_steps',
            'mc_technical_documents', 'mc_ai_requests']);
    }

    public function down(): void
    {
        foreach (['mc_ai_usage', 'mc_ai_requests', 'mc_technical_documents', 'mc_assembly_steps', 'mc_cutting_pieces', 'mc_cutting_sheets', 'mc_material_offcuts', 'mc_cutting_plans',
            'mc_project_assemblies', 'mc_project_hardware', 'mc_project_materials', 'mc_project_components', 'mc_project_modules', 'mc_project_dimensions',
            'mc_project_requirements', 'mc_project_versions', 'mc_projects', 'mc_parametric_rules', 'mc_furniture_templates', 'mc_hardware_rules', 'mc_hardware',
            'mc_material_prices', 'mc_materials', 'mc_material_colors', 'mc_suppliers'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
