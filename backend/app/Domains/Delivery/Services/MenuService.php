<?php

namespace App\Domains\Delivery\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Botecos\Services\BtMedia;
use App\Domains\Delivery\Models\Option;
use App\Domains\Delivery\Models\OptionGroup;
use App\Domains\Delivery\Models\Product;
use App\Domains\Delivery\Models\Section;
use App\Domains\Delivery\Models\Store;
use App\Domains\Delivery\Support\DlCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** Cardápio: seções, produtos, combos, variações, adicionais e estoque. */
class MenuService
{
    public function __construct(private readonly BtMedia $media, private readonly AuditLogger $audit) {}

    public function saveSection(Store $s, array $d, ?int $id): Section
    {
        $f = ['name' => DlCatalog::clean($d['name'], 80) ?? 'Seção', 'active' => (bool) ($d['active'] ?? true)];
        if ($id) {
            $x = Section::where('store_id', $s->id)->findOrFail($id);
            $x->update($f);

            return $x;
        }
        if ($s->sections()->count() >= 40) {
            throw new TrackingException('too_many_sections', 'O cardápio aceita até 40 seções.', 422);
        }

        return Section::create($f + ['store_id' => $s->id, 'position' => (int) $s->sections()->max('position') + 1]);
    }

    /** Os produtos da seção não somem: ficam em "Outros". */
    public function deleteSection(Store $s, int $id): void
    {
        Section::where('store_id', $s->id)->findOrFail($id)->delete();
    }

    /** @param array{sections?: int[], products?: int[]} $d */
    public function reorder(Store $s, array $d): void
    {
        DB::transaction(function () use ($s, $d) {
            foreach (['sections' => Section::class, 'products' => Product::class] as $k => $model) {
                foreach (array_values($d[$k] ?? []) as $i => $id) {
                    $model::where('store_id', $s->id)->whereKey($id)->update(['position' => $i + 1]);
                }
            }
        });
    }

    public function saveProduct(Store $s, array $d, ?int $id, int $by): Product
    {
        $p = $id ? Product::where('store_id', $s->id)->findOrFail($id) : new Product(['store_id' => $s->id]);
        if (! $id && $s->products()->count() >= (int) config('onibus.delivery.max_products')) {
            throw new TrackingException('too_many_products', 'Limite de produtos do cardápio atingido.', 422);
        }
        if (! empty($d['section_id']) && ! Section::where('store_id', $s->id)->whereKey($d['section_id'])->exists()) {
            throw new TrackingException('invalid_section', 'Seção não encontrada nesta loja.', 422);
        }
        $f = array_intersect_key($d, array_flip(['section_id', 'kind', 'price_cents', 'promo_cents', 'promo_until', 'prep_min', 'max_qty', 'allow_note', 'adults_only', 'track_stock', 'stock', 'active', 'sold_out']));
        foreach (['name' => 120, 'description' => 800, 'sku' => 40] as $k => $max) {
            if (array_key_exists($k, $d)) {
                $f[$k] = DlCatalog::clean($d[$k], $max);
            }
        }
        $old = $id ? $p->only(['price_cents', 'promo_cents']) : [];
        $p->fill($f);
        if (! $p->name) {
            throw new TrackingException('invalid_name', 'Informe o nome do produto.', 422);
        }
        if ($p->promo_cents !== null && $p->promo_cents >= $p->price_cents) {
            throw new TrackingException('invalid_promo', 'O preço promocional precisa ser menor que o preço normal.', 422);
        }
        DB::transaction(function () use ($p, $d, $s, $id) {
            $id || $p->position = (int) $s->products()->max('position') + 1;
            $p->save();
            if (array_key_exists('groups', $d)) {
                $this->saveGroups($p, (array) $d['groups']);
            }
        });
        $new = $p->only(['price_cents', 'promo_cents']);
        if ($old !== $new) {
            $this->audit->log($id ? 'delivery.product_price' : 'delivery.product_created', $p, ['from' => $old, 'to' => $new], $by);
        }

        return $p->load('groups.options');
    }

    /** Grava os grupos inteiros: o que não veio sai. Ids de outro produto são ignorados. */
    private function saveGroups(Product $p, array $groups): void
    {
        $keep = [];
        $mine = OptionGroup::where('product_id', $p->id)->pluck('id')->all();
        foreach (array_values($groups) as $i => $g) {
            $name = DlCatalog::clean($g['name'] ?? null, 80) ?? throw new TrackingException('invalid_group', 'Dê um nome para cada grupo de opções.', 422);
            $options = array_values(array_filter((array) ($g['options'] ?? []), fn ($o) => DlCatalog::clean($o['name'] ?? null, 100)));
            [$min, $max] = [(int) ($g['min'] ?? 0), (int) ($g['max'] ?? 1)];
            $room = array_sum(array_map(fn ($o) => ($o['active'] ?? true) ? max(1, (int) ($o['max_qty'] ?? 1)) : 0, $options));
            if (! $options || $max < 1 || $min > $max) {
                throw new TrackingException('invalid_group', "Confira “{$name}”: precisa ter opções, e o mínimo não pode passar do máximo.", 422);
            }
            if ($min > $room) {
                throw new TrackingException('invalid_group', "“{$name}” pede {$min} escolhas, mas as opções ativas não chegam a isso.", 422);
            }
            $row = OptionGroup::updateOrCreate(['id' => in_array((int) ($g['id'] ?? 0), $mine, true) ? (int) $g['id'] : null], ['product_id' => $p->id, 'name' => $name, 'kind' => $g['kind'] ?? 'addon', 'min' => $min, 'max' => $max, 'pricing' => $g['pricing'] ?? 'sum', 'position' => $i + 1]);
            $keep[] = $row->id;
            $ids = $row->options()->pluck('id')->all();
            $kept = [];
            foreach ($options as $j => $o) {
                $kept[] = Option::updateOrCreate(['id' => in_array((int) ($o['id'] ?? 0), $ids, true) ? (int) $o['id'] : null], ['group_id' => $row->id, 'name' => DlCatalog::clean($o['name'], 100), 'price_cents' => (int) ($o['price_cents'] ?? 0),
                    'max_qty' => max(1, (int) ($o['max_qty'] ?? 1)), 'active' => (bool) ($o['active'] ?? true), 'position' => $j + 1])->id;
            }
            Option::where('group_id', $row->id)->whereNotIn('id', $kept)->delete();
        }
        OptionGroup::where('product_id', $p->id)->whereNotIn('id', $keep)->delete();
    }

    /** Troca rápida na correria: esgotado, ativo ou estoque. */
    public function quick(Store $s, int $id, array $d): Product
    {
        $p = Product::where('store_id', $s->id)->findOrFail($id);
        $p->update(array_intersect_key($d, array_flip(['sold_out', 'active', 'stock'])));

        return $p;
    }

    public function photo(Store $s, int $id, UploadedFile $file): Product
    {
        $p = Product::where('store_id', $s->id)->findOrFail($id);
        $path = $this->media->single($file, "delivery/{$s->id}/produtos", 720, 240);
        BtMedia::delete($p->photo_path);
        $p->update(['photo_path' => $path, 'hidden' => false]);

        return $p;
    }

    /** Pedidos antigos guardam a própria fotografia do produto; apagar não muda o histórico. */
    public function deleteProduct(Store $s, int $id, int $by): void
    {
        $p = Product::where('store_id', $s->id)->findOrFail($id);
        BtMedia::delete($p->photo_path);
        $p->update(['photo_path' => null, 'active' => false]);
        $p->delete();
        $this->audit->log('delivery.product_deleted', $p, ['name' => $p->name], $by);
    }

    public function duplicate(Store $s, int $id, int $by): Product
    {
        $p = Product::with('groups.options')->where('store_id', $s->id)->findOrFail($id);
        $d = $p->only(['section_id', 'kind', 'description', 'price_cents', 'prep_min', 'max_qty', 'allow_note', 'adults_only']) + ['name' => mb_substr("{$p->name} (cópia)", 0, 120), 'active' => false];
        $d['groups'] = $p->groups->map(fn ($g) => $g->only(['name', 'kind', 'min', 'max', 'pricing']) + ['options' => $g->options->map(fn ($o) => $o->only(['name', 'price_cents', 'max_qty', 'active']))->all()])->all();

        return $this->saveProduct($s, $d, null, $by);
    }
}
