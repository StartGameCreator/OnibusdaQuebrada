<?php

namespace App\Domains\Gambiras\Support;

use Illuminate\Support\Str;

/**
 * Regras de conteúdo do Gambiras:
 * - fora do escopo: veículos e imóveis vão para os projetos próprios (Imóveis da Quebrada);
 * - proibidos: armas, drogas, remédios controlados, venda de animais, documentos, contas e
 *   golpes clássicos, falsificados;
 * - sinais de golpe mandam o anúncio para análise antes de publicar.
 * As listas usam palavras inteiras sem acento; ajuste aqui conforme a moderação aprender.
 */
final class ListingRules
{
    public const DEALS = ['sale' => 'Venda', 'trade' => 'Gambira (troca)', 'donation' => 'Doação', 'service' => 'Serviço'];

    public const CONDITIONS = ['new' => 'Novo', 'like_new' => 'Seminovo', 'good' => 'Bom estado', 'used' => 'Usado', 'for_parts' => 'Para conserto/peças'];

    public const DELIVERY = ['meet' => 'Combinar encontro', 'deliver' => 'Entrego na região', 'ship' => 'Envio pelos Correios'];

    public const REPORT_REASONS = ['scam' => 'Golpe ou fraude', 'prohibited' => 'Produto proibido', 'wrong_category' => 'Categoria errada / veículo ou imóvel', 'offensive' => 'Conteúdo ofensivo', 'harassment' => 'Assédio na conversa', 'other' => 'Outro'];

    private const VEHICLES = ['carro', 'carros', 'moto', 'motos', 'motocicleta', 'caminhao', 'caminhonete', 'onibus', 'van', 'utilitario', 'sedan', 'hatch', 'suv', 'pickup', 'picape', 'jet ski', 'lancha', 'trator',
        'gol', 'palio', 'uno', 'celta', 'onix', 'hb20', 'corolla', 'civic', 'cg 160', 'cg 150', 'biz 125', 'fan 160', 'titan 160', 'fazer 250', 'xre 300', 'renavam', 'documento do carro', 'documento da moto', 'quitado ipva'];

    private const REAL_ESTATE = ['apartamento', 'apto', 'kitnet', 'kitinete', 'casa para alugar', 'casa a venda', 'casa para vender', 'vendo casa', 'alugo casa', 'aluga se casa', 'lote', 'terreno', 'chacara', 'sobrado', 'imovel', 'imoveis', 'barracao para alugar', 'quarto para alugar', 'alugo quarto'];

    private const PROHIBITED = ['arma', 'armas', 'revolver', 'pistola 9mm', 'pistola 380', 'espingarda', 'municao', 'municoes', 'airsoft', 'simulacro', 'soco ingles', 'canivete automatico',
        'maconha', 'cocaina', 'lanca perfume', 'ecstasy', 'lsd', 'droga', 'drogas', 'anabolizante', 'anabolizantes', 'ozempic', 'sibutramina', 'rivotril', 'clonazepam', 'receita medica', 'remedio controlado', 'tarja preta', 'abortivo', 'cytotec',
        'cnh falsa', 'rg falso', 'diploma falso', 'atestado medico', 'conta bancaria', 'conta laranja', 'cartao clonado', 'chip habilitado', 'seguidores', 'conta do instagram', 'conta do free fire',
        'replica', 'primeira linha', 'falsificado', 'pirata', 'desbloqueio de imei', 'troca de imei', 'roubado', 'sem nota e sem procedencia'];

    private const ANIMALS_SALE = ['vendo filhote', 'vendo filhotes', 'filhotes a venda', 'filhote a venda', 'vendo cachorro', 'vendo gato', 'vendo calopsita', 'vendo papagaio', 'vendo passaro', 'vendo pássaro', 'filhote de'];

    private const SCAM_SIGNS = ['pix antecipado', 'so pix', 'deposito antecipado', 'pagamento adiantado', 'paga o frete antes', 'envio apos pagamento', 'chama no whats', 'chama no zap', 'me chama no', 'link de pagamento', 'boleto', 'transferencia antes', 'leilao', 'caixa misteriosa'];

    private static function plain(string $t): string
    {
        return ' '.trim(preg_replace('/[^a-z0-9 ]+/', ' ', Str::lower(Str::ascii($t)))).' ';
    }

    private static function hits(string $text, array $words): array
    {
        $p = self::plain($text);
        $out = [];
        foreach ($words as $w) {
            $w = trim(preg_replace('/[^a-z0-9 ]+/', ' ', Str::lower(Str::ascii($w))));
            if ($w !== '' && str_contains($p, ' '.$w.' ')) {
                $out[] = $w;
            }
        }

        return $out;
    }

    /** @return array{code:string,message:string}|null  motivo para RECUSAR na hora */
    public static function block(string $title, string $description, string $category, string $deal): ?array
    {
        $text = $title.' '.$description;
        $veh = self::hits($title, self::VEHICLES);
        if ($veh && ! in_array($category, ['esportes', 'infantil', 'colecionaveis'], true) && ! self::hits($title, ['miniatura', 'brinquedo', 'capacete', 'peca', 'pecas', 'pneu', 'acessorio', 'acessorios', 'som', 'carrinho', 'controle remoto', 'celular', 'smartphone', 'motorola', 'moto g', 'moto e', 'moto x', 'capinha', 'pelicula', 'cadeirinha', 'bebe conforto', 'tapete', 'capa'])) {
            return ['code' => 'out_of_scope_vehicle', 'message' => 'Veículos não são anunciados no Gambiras: anuncie no Carangos da Quebrada (carangos.daquebrada.app.br). Peças e acessórios podem, se não forem o veículo.'];
        }
        if (self::hits($title, self::REAL_ESTATE)) {
            return ['code' => 'out_of_scope_realestate', 'message' => 'Imóveis (casa, apartamento, lote, aluguel de quarto) são anunciados no Imóveis da Quebrada.'];
        }
        if ($p = self::hits($text, self::PROHIBITED)) {
            return ['code' => 'prohibited', 'message' => 'Este anúncio parece oferecer algo proibido no Gambiras ('.implode(', ', array_slice($p, 0, 3)).'). Se for um engano, reescreva o título e a descrição.'];
        }
        if ($category === 'pets' && ($deal === 'sale' || self::hits($text, self::ANIMALS_SALE))) {
            if ($deal === 'sale' && ! self::hits($title, ['racao', 'coleira', 'caixa de transporte', 'casinha', 'aquario', 'gaiola', 'cama', 'comedouro', 'brinquedo', 'roupa', 'arranhador', 'areia'])) {
                return ['code' => 'animals_sale', 'message' => 'Não é permitido vender animais. Na categoria Pets, anuncie acessórios ou animais para adoção (como Doação).'];
            }
        }

        return null;
    }

    /** Motivos para mandar para ANÁLISE antes de publicar (não recusa). */
    public static function reviewReasons(string $title, string $description, ?int $priceCents, bool $newAccount): array
    {
        $r = [];
        if ($s = self::hits($title.' '.$description, self::SCAM_SIGNS)) {
            $r[] = 'possível golpe: '.implode(', ', array_slice($s, 0, 3));
        }
        if ($priceCents !== null && $priceCents >= (int) config('onibus.gambiras.review_price_over_cents')) {
            $r[] = 'valor alto';
        }
        if ($newAccount && $priceCents !== null && $priceCents >= 100000) {
            $r[] = 'conta nova com valor acima de R$ 1.000';
        }
        if (preg_match('~https?://|www\.~i', $description)) {
            $r[] = 'link externo na descrição';
        }

        return $r;
    }
}
