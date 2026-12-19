<?php

namespace App\Domains\Marcenaria\Erp;

use App\Domains\Marcenaria\Engine\Barcode;
use App\Domains\Marcenaria\Models\HardwareItem;
use App\Domains\Marcenaria\Models\Inventory;
use App\Domains\Marcenaria\Models\Material;
use App\Domains\Marcenaria\Models\MaterialPrice;
use App\Domains\Marcenaria\Models\Offcut;
use App\Domains\Marcenaria\Models\PriceTable;
use App\Domains\Marcenaria\Models\Product;
use App\Domains\Marcenaria\Models\ProductPrice;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\DB;

/**
 * Produtos, tabelas de preço e catálogo do PDV (ADR-074).
 * Preço SEMPRE do banco: tabela escolhida → preço do produto nela; sem preço na tabela → preço base do produto.
 */
class PosCatalogService
{
    /** Configurações do PDV da marcenaria, com padrões neutros (nada cobrado/limitado sem a marcenaria decidir). */
    public static function settings(Workshop $w): array
    {
        $s = $w->pos_settings ?? [];

        return [
            'discount_limit_bp' => (int) ($s['discount_limit_bp'] ?? 0),
            'cut_price_cents' => isset($s['cut_price_cents']) ? (int) $s['cut_price_cents'] : null,
            'edge_price_m_cents' => isset($s['edge_price_m_cents']) ? (int) $s['edge_price_m_cents'] : null,
            'edge_waste_pct' => (int) ($s['edge_waste_pct'] ?? 0),
            'cut_policy' => in_array($s['cut_policy'] ?? null, ['proportional', 'full_sheet'], true) ? $s['cut_policy'] : 'proportional',
            'scale_plu_digits' => (int) ($s['scale_plu_digits'] ?? 5),
            'scale_mode' => ($s['scale_mode'] ?? 'weight') === 'price' ? 'price' : 'weight',
            'receipt_width' => (int) ($s['receipt_width'] ?? 80) === 58 ? 58 : 80,
            'receipt_header' => (string) ($s['receipt_header'] ?? ''),
            'receipt_footer' => (string) ($s['receipt_footer'] ?? ''),
            'allow_negative_stock' => (bool) ($s['allow_negative_stock'] ?? true),
            'purchase_auto_approve_cents' => isset($s['purchase_auto_approve_cents']) ? (int) $s['purchase_auto_approve_cents'] : null,
        ];
    }

    public function productArray(Product $p, bool $costs, array $tablePrices = [], ?float $stock = null): array
    {
        return ['id' => $p->id, 'sku' => $p->sku, 'barcode' => $p->barcode, 'plu' => $p->plu, 'kind' => $p->kind, 'name' => $p->name, 'description' => $p->description,
            'category' => $p->category, 'subcategory' => $p->subcategory, 'brand' => $p->brand, 'manufacturer' => $p->manufacturer, 'vendor_name' => $p->vendor_name,
            'unit' => $p->unit, 'material_id' => $p->material_id, 'hardware_id' => $p->hardware_id, 'length_mm' => $p->length_mm, 'width_mm' => $p->width_mm,
            'thickness_mm' => $p->thickness_mm, 'weight_g' => $p->weight_g, 'color' => $p->color, 'texture' => $p->texture,
            'price_cents' => (int) $p->price_cents, 'price_m2_cents' => $p->price_m2_cents !== null ? (int) $p->price_m2_cents : null, 'prices' => (object) $tablePrices,
            'min_stock' => $p->min_stock, 'max_stock' => $p->max_stock, 'location' => $p->location, 'fiscal' => $p->fiscal,
            'track_stock' => $p->track_stock, 'weighable' => $p->weighable, 'pos_visible' => $p->pos_visible, 'active' => $p->active, 'stock' => $stock]
            + ($costs ? ['cost_cents' => $p->cost_cents !== null ? (int) $p->cost_cents : null, 'avg_cost_cents' => $p->avg_cost_cents !== null ? (int) $p->avg_cost_cents : null] : []);
    }

    /** Lista para a tela de produtos (com busca) ou para o catálogo do PDV (só ativos e visíveis). */
    public function products(int $workshopId, bool $costs, array $f = []): array
    {
        $q = Product::where('workshop_id', $workshopId)
            ->when($f['pos'] ?? false, fn ($q) => $q->where('active', true)->where('pos_visible', true))
            ->when(($f['q'] ?? '') !== '', fn ($q) => $q->where(fn ($w) => $w->whereLikeText('name', '%'.str_replace(['%', '_'], ['\%', '\_'], $f['q']).'%')->orWhere('sku', $f['q'])->orWhere('barcode', $f['q'])))
            ->when($f['category'] ?? null, fn ($q, $c) => $q->where('category', $c))
            ->orderBy('category')->orderBy('name');
        $list = $q->limit((int) ($f['limit'] ?? 5000))->get();
        $ids = $list->pluck('id');
        $prices = ProductPrice::whereIn('product_id', $ids)->whereIn('price_table_id', PriceTable::where('workshop_id', $workshopId)->select('id'))->get()->groupBy('product_id');
        $stock = Inventory::where('workshop_id', $workshopId)->where('item_type', 'product')->whereIn('item_id', $ids)->pluck('quantity', 'item_id');

        return $list->map(fn ($p) => $this->productArray($p, $costs, ($prices[$p->id] ?? collect())->mapWithKeys(fn ($x) => [$x->price_table_id => (int) $x->price_cents])->all(),
            isset($stock[$p->id]) ? (float) $stock[$p->id] : null))->values()->all();
    }

    public function saveProduct(int $workshopId, array $d, ?int $id, bool $canPrice, bool $costs): Product
    {
        if (isset($d['unit']) && ! isset(McCatalog::SALE_UNITS[$d['unit']])) {
            throw new TrackingException('invalid_unit', 'Unidade inválida.', 422);
        }
        if (! empty($d['barcode']) && ! Barcode::valid($d['barcode'])) {
            throw new TrackingException('invalid_barcode', 'Código de barras inválido (confira o dígito verificador).', 422);
        }
        if (! empty($d['material_id']) && ! Material::whereKey($d['material_id'])->where(fn ($q) => $q->whereNull('workshop_id')->orWhere('workshop_id', $workshopId))->exists()) {
            throw new TrackingException('not_found', 'Material não encontrado no catálogo.', 404);
        }
        if (! empty($d['hardware_id']) && ! HardwareItem::whereKey($d['hardware_id'])->where(fn ($q) => $q->whereNull('workshop_id')->orWhere('workshop_id', $workshopId))->exists()) {
            throw new TrackingException('not_found', 'Ferragem não encontrada no catálogo.', 404);
        }
        $p = $id ? Product::where('workshop_id', $workshopId)->findOrFail($id) : new Product(['workshop_id' => $workshopId]);
        foreach (['sku' => 'sku', 'barcode' => 'barcode', 'plu' => 'plu'] as $k => $label) {
            if (! empty($d[$k]) && Product::where('workshop_id', $workshopId)->where($k, $d[$k])->when($p->id, fn ($q) => $q->whereKeyNot($p->id))->exists()) {
                throw new TrackingException($k.'_taken', match ($k) {
                    'sku' => 'Já existe um produto com este SKU.', 'barcode' => 'Já existe um produto com este código de barras.', default => 'Já existe um produto com este código de balança.'
                }, 422);
            }
        }
        if ($p->exists && ! $canPrice) { // sem "alterar preços" não mexe em preço
            unset($d['price_cents'], $d['price_m2_cents']);
        }
        if (! $costs) {
            unset($d['cost_cents'], $d['avg_cost_cents']);
        }
        if (($d['kind'] ?? $p->kind) === 'sheet' && empty($d['material_id'] ?? $p->material_id)) {
            throw new TrackingException('sheet_needs_material', 'Chapa precisa estar ligada a um material do catálogo técnico (medidas da chapa).', 422);
        }
        $p->fill($d)->save();

        return $p;
    }

    /** Importação CSV (separador ; ou ,). Colunas: sku;nome;preco;unidade;codigo_barras;categoria;custo;tipo. Linhas com erro voltam no relatório. */
    public function importCsv(int $workshopId, string $csv, bool $canPrice, bool $costs): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? $csv;
        $lines = preg_split('/\r\n|\n|\r/', trim($csv)) ?: [];
        if (count($lines) < 2 || count($lines) > 5001) {
            throw new TrackingException('invalid_csv', 'Envie um CSV com cabeçalho e de 1 a 5.000 linhas.', 422);
        }
        $sep = substr_count($lines[0], ';') >= substr_count($lines[0], ',') ? ';' : ',';
        $head = array_map(fn ($h) => mb_strtolower(trim($h)), str_getcsv($lines[0], $sep));
        if (! in_array('sku', $head, true) || ! in_array('nome', $head, true)) {
            throw new TrackingException('invalid_csv', 'O cabeçalho precisa ter as colunas sku e nome.', 422);
        }
        $money = function ($v) { // "1.234,56", "1234.56", "R$ 10" → centavos
            $v = trim(str_replace(['R$', ' '], '', (string) $v));
            if ($v === '') {
                return null;
            }
            $v = str_contains($v, ',') ? str_replace(',', '.', str_replace('.', '', $v)) : $v;
            if (! is_numeric($v) || (float) $v < 0) {
                throw new TrackingException('invalid_row', 'Valor em dinheiro inválido.', 422);
            }

            return (int) round((float) $v * 100);
        };
        $ok = 0;
        $errors = [];
        foreach (array_slice($lines, 1) as $i => $line) {
            if (trim($line) === '') {
                continue;
            }
            $row = array_combine($head, array_pad(str_getcsv($line, $sep), count($head), null));
            try {
                $existing = Product::where('workshop_id', $workshopId)->where('sku', trim((string) $row['sku']))->first();
                $d = array_filter(['sku' => trim((string) $row['sku']), 'name' => trim((string) $row['nome']), 'unit' => isset($row['unidade']) && $row['unidade'] !== '' ? mb_strtolower(trim($row['unidade'])) : null,
                    'barcode' => isset($row['codigo_barras']) && trim($row['codigo_barras']) !== '' ? trim($row['codigo_barras']) : null, 'category' => isset($row['categoria']) ? trim($row['categoria']) ?: null : null,
                    'price_cents' => $money($row['preco'] ?? null), 'cost_cents' => $money($row['custo'] ?? null),
                    'kind' => isset($row['tipo']) && isset(McCatalog::PRODUCT_KINDS[trim($row['tipo'])]) ? trim($row['tipo']) : null], fn ($v) => $v !== null);
                if ($d['sku'] === '' || mb_strlen($d['sku']) > 60 || ($d['name'] ?? '') === '' || mb_strlen($d['name']) > 160) {
                    throw new TrackingException('invalid_row', 'SKU e nome são obrigatórios (até 60 e 160 caracteres).', 422);
                }
                DB::transaction(fn () => $this->saveProduct($workshopId, $d, $existing?->id, $canPrice || ! $existing, $costs));
                $ok++;
            } catch (TrackingException $e) {
                $errors[] = ['line' => $i + 2, 'error' => $e->getMessage()];
            }
        }

        return ['imported' => $ok, 'errors' => array_slice($errors, 0, 200), 'error_count' => count($errors)];
    }

    public function tables(int $workshopId): array
    {
        return PriceTable::where('workshop_id', $workshopId)->orderByDesc('is_default')->orderBy('name')->get()
            ->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'kind' => $t->kind, 'is_default' => $t->is_default, 'active' => $t->active,
                'valid_from' => $t->valid_from?->toDateString(), 'valid_until' => $t->valid_until?->toDateString()])->all();
    }

    /** Preço de um produto: tabela vigente → preço da tabela; senão preço base. */
    public function priceOf(Product $p, ?PriceTable $table): int
    {
        if ($table && $table->active && (! $table->valid_from || $table->valid_from->lte(today())) && (! $table->valid_until || $table->valid_until->gte(today()))) {
            $v = ProductPrice::where('price_table_id', $table->id)->where('product_id', $p->id)->value('price_cents');
            if ($v !== null) {
                return (int) $v;
            }
        }

        return (int) $p->price_cents;
    }

    /** Dados de chapa (tamanho e preço) para peça cortada: tamanho do cadastro técnico; preço do produto (m² e chapa). */
    public function sheetFor(Product $p): array
    {
        $m = $p->material_id ? Material::find($p->material_id) : null;
        if (! $m || ! $m->sheet_length_mm || ! $m->sheet_width_mm) {
            throw new TrackingException('no_sheet_size', 'O material deste produto não tem o tamanho da chapa cadastrado.', 422);
        }

        return ['sheet_length_mm' => (int) $m->sheet_length_mm, 'sheet_width_mm' => (int) $m->sheet_width_mm, 'grain' => $m->grain !== 'none', 'thickness_mm' => $m->thickness_mm, 'material_id' => $m->id];
    }

    /** Busca por código: SKU, código de barras, código de balança (etiqueta EAN-13 com prefixo 2) ou QR "mc:p:{id}" / "mc:o:{id}" (sobra). */
    public function lookup(Workshop $w, string $code, ?int $tableId): array
    {
        $code = trim($code);
        $table = $tableId ? PriceTable::where('workshop_id', $w->id)->find($tableId) : null;
        if (preg_match('/^mc:o:(\d+)$/', $code, $mm) || preg_match('/^SB-\d{6,}$/i', $code)) { // etiqueta da sobra: QR mc:o:{id} ou código SB-000001 (ADR-076)
            $o = isset($mm[1]) ? Offcut::where('workshop_id', $w->id)->findOrFail((int) $mm[1]) : Offcut::where('workshop_id', $w->id)->where('code', strtoupper($code))->firstOrFail();

            return ['type' => 'offcut', 'offcut' => ['id' => $o->id, 'material_id' => $o->material_id, 'length_mm' => $o->length_mm, 'width_mm' => $o->width_mm, 'thickness_mm' => $o->thickness_mm, 'status' => $o->status]];
        }
        $s = self::settings($w);
        $label = Barcode::scaleLabel($code, ['plu_digits' => $s['scale_plu_digits'], 'mode' => $s['scale_mode']]);
        if ($label) {
            $p = Product::where('workshop_id', $w->id)->where('active', true)->where('plu', $label['plu'])->first()
                ?? throw new TrackingException('not_found', 'Etiqueta de balança de um produto não cadastrado (código '.$label['plu'].').', 404);
            $price = $this->priceOf($p, $table);
            if (isset($label['weight_g'])) {
                $qty = $label['weight_g'] / 1000; // kg

                return ['type' => 'product', 'product_id' => $p->id, 'quantity' => round($qty, 3), 'unit_price_cents' => $price, 'from_scale' => true];
            }
            // etiqueta de preço: a quantidade sai do preço impresso ÷ preço do kg
            if ($price <= 0) {
                throw new TrackingException('no_price', 'Produto de balança sem preço cadastrado.', 422);
            }

            return ['type' => 'product', 'product_id' => $p->id, 'quantity' => round($label['price_cents'] / $price, 3), 'unit_price_cents' => $price, 'label_total_cents' => $label['price_cents'], 'from_scale' => true];
        }
        $id = preg_match('/^mc:p:(\d+)$/', $code, $mm) ? (int) $mm[1] : null;
        $p = Product::where('workshop_id', $w->id)->where('active', true)
            ->where(fn ($q) => $id ? $q->whereKey($id) : $q->where('barcode', $code)->orWhere('sku', $code))->first()
            ?? throw new TrackingException('not_found', 'Nenhum produto com este código.', 404);

        return ['type' => 'product', 'product_id' => $p->id, 'quantity' => 1, 'unit_price_cents' => $this->priceOf($p, $table), 'from_scale' => false];
    }

    /** Catálogo completo para o PDV guardar no aparelho (funciona sem internet). version muda quando algo muda. */
    public function snapshot(Workshop $w, bool $costs): array
    {
        $products = $this->products($w->id, false, ['pos' => true]);
        $tables = array_values(array_filter($this->tables($w->id), fn ($t) => $t['active']));
        $materials = Material::whereIn('id', array_filter(array_column($products, 'material_id')))->get(['id', 'name', 'sheet_length_mm', 'sheet_width_mm', 'thickness_mm', 'grain'])
            ->map(fn ($m) => ['id' => $m->id, 'name' => $m->name, 'sheet_length_mm' => $m->sheet_length_mm, 'sheet_width_mm' => $m->sheet_width_mm, 'thickness_mm' => $m->thickness_mm, 'grain' => $m->grain !== 'none'])->values()->all();
        $offcuts = Offcut::where('workshop_id', $w->id)->where('status', 'available')->orderByDesc('id')->limit(500)->get(['id', 'code', 'material_id', 'length_mm', 'width_mm', 'thickness_mm', 'location'])->toArray();
        $body = ['products' => $products, 'tables' => $tables, 'materials' => $materials, 'offcuts' => $offcuts, 'settings' => self::settings($w),
            'units' => McCatalog::SALE_UNITS, 'methods' => McCatalog::PAYMENT_METHODS,
            // cabeçalho do cupom impresso sem internet (só dados públicos da vitrine)
            'company' => ['trade_name' => $w->trade_name, 'legal_name' => $w->legal_name, 'document' => $w->document_masked, 'address' => $w->address, 'phone' => $w->phone]];

        return ['version' => substr(hash('sha256', json_encode($body)), 0, 16), 'generated_at' => now()->toIso8601String()] + $body;
    }

    /** Preços de uma tabela: [{product_id, price_cents|null}] — null remove (volta ao preço base). */
    public function setTablePrices(int $workshopId, int $tableId, array $rows): int
    {
        $t = PriceTable::where('workshop_id', $workshopId)->findOrFail($tableId);
        $valid = Product::where('workshop_id', $workshopId)->whereIn('id', array_column($rows, 'product_id'))->pluck('id')->flip();
        $n = 0;
        DB::transaction(function () use ($rows, $t, $valid, &$n) {
            foreach ($rows as $r) {
                if (! isset($valid[$r['product_id']])) {
                    continue;
                }
                if ($r['price_cents'] === null) {
                    ProductPrice::where('price_table_id', $t->id)->where('product_id', $r['product_id'])->delete();
                } else {
                    ProductPrice::updateOrCreate(['price_table_id' => $t->id, 'product_id' => $r['product_id']], ['price_cents' => (int) $r['price_cents']]);
                }
                $n++;
            }
        });

        return $n;
    }

    /** Preço de chapa vindo do catálogo de custo (mc_material_prices) — só para sugerir no cadastro, nunca para vender direto. */
    public function suggestedSheetCost(int $workshopId, int $materialId): ?array
    {
        $p = MaterialPrice::where('workshop_id', $workshopId)->where('material_id', $materialId)->orderByDesc('price_updated_at')->first();

        return $p ? ['price_sheet_cents' => $p->price_sheet_cents, 'price_m2_cents' => $p->price_m2_cents] : null;
    }
}
