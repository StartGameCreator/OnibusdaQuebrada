<?php

use App\Domains\Barbearia\Store\NuvemshopMapper;

/** Conversão dos produtos da Nuvemshop (formato da documentação 2025-03). */
return [
    'nuvemshop_produto' => function () {
        $f = [];
        $p = ['id' => 144, 'published' => true, 'canonical_url' => 'https://loja.lojavirtualnuvem.com.br/produtos/pomada-matte/',
            'name' => ['pt' => 'Pomada Matte 80g', 'es' => 'Pomada'], 'description' => ['pt' => '<p>Fixação <b>forte</b> &amp; efeito seco.</p><p>Linha barbearia.</p>'],
            'brand' => 'Quebrada Pro', 'tags' => 'cabelo,pomada', 'categories' => [['id' => 7, 'name' => ['pt' => 'Cabelo']]],
            'images' => [['src' => 'https://cdn.example/2.webp', 'position' => 2], ['src' => 'https://cdn.example/1.webp', 'position' => 1]],
            'variants' => [['price' => '39.90', 'promotional_price' => '34.90', 'stock' => 0, 'stock_management' => true],
                ['price' => '29.90', 'promotional_price' => null, 'stock' => 5, 'stock_management' => true]],
            'updated_at' => '2026-12-01T10:00:00-03:00'];
        $r = NuvemshopMapper::product($p);
        $r['name'] === 'Pomada Matte 80g' || $f[] = 'nome pt';
        $r['summary'] === 'Fixação forte & efeito seco. Linha barbearia.' || $f[] = 'resumo sem HTML: '.$r['summary'];
        $r['image_url'] === 'https://cdn.example/1.webp' || $f[] = 'imagem da posição 1';
        // menor preço efetivo: 29,90 (sem promo) < 34,90 (promo da outra variação)
        [$r['price_cents'], $r['promo_cents']] === [2990, null] || $f[] = 'preço: '.json_encode([$r['price_cents'], $r['promo_cents']]);
        $r['in_stock'] === true || $f[] = 'estoque de uma variação basta';
        $r['category_ids'] === [7] || $f[] = 'categorias';
        $p2 = $p;
        $p2['variants'] = [['price' => '39.90', 'promotional_price' => '34.90', 'stock' => 0, 'stock_management' => true]];
        $r2 = NuvemshopMapper::product($p2);
        [$r2['price_cents'], $r2['promo_cents'], $r2['in_stock']] === [3990, 3490, false] || $f[] = 'promo e sem estoque';
        NuvemshopMapper::product(['published' => false] + $p) === null || $f[] = 'não publicado fica fora';
        NuvemshopMapper::product(['canonical_url' => 'http://inseguro'] + $p) === null || $f[] = 'link sem https fica fora';
        NuvemshopMapper::product(array_diff_key($p, ['canonical_url' => 1])) === null || $f[] = 'sem link fica fora';
        NuvemshopMapper::product(['name' => 'Óleo para barba'] + $p)['name'] === 'Óleo para barba' || $f[] = 'nome string';
        $p3 = $p;
        $p3['variants'] = [['price' => '10.00', 'stock_management' => false, 'stock' => null]];
        NuvemshopMapper::product($p3)['in_stock'] === true || $f[] = 'sem controle de estoque = disponível';

        return $f;
    },
    'nuvemshop_paginacao' => function () {
        $f = [];
        $link = '<https://api.nuvemshop.com.br/2025-03/1/products?page=3&per_page=200>; rel="next", <https://api.nuvemshop.com.br/2025-03/1/products?page=9&per_page=200>; rel="last"';
        NuvemshopMapper::nextLink($link) === 'https://api.nuvemshop.com.br/2025-03/1/products?page=3&per_page=200' || $f[] = 'next';
        NuvemshopMapper::nextLink('<https://x/products?page=1>; rel="first"') === null || $f[] = 'sem next';
        NuvemshopMapper::nextLink(null) === null || $f[] = 'sem header';
        NuvemshopMapper::cents('19.00') === 1900 || $f[] = 'centavos';

        return $f;
    },
];
