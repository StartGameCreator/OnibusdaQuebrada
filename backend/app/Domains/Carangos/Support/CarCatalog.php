<?php

namespace App\Domains\Carangos\Support;

use Illuminate\Support\Str;

/** Listas fechadas e regras de conteúdo do Carangos da Quebrada. */
final class CarCatalog
{
    public const TYPES = ['car' => 'Carros', 'motorcycle' => 'Motos', 'truck' => 'Caminhões', 'van' => 'Utilitários e vans'];

    public const CONDITIONS = ['used' => 'Usado', 'new' => '0 km'];

    public const FUELS = ['flex' => 'Flex', 'gasoline' => 'Gasolina', 'ethanol' => 'Etanol', 'diesel' => 'Diesel', 'electric' => 'Elétrico', 'hybrid' => 'Híbrido', 'gnv' => 'GNV'];

    public const TRANSMISSIONS = ['manual' => 'Manual', 'automatic' => 'Automático', 'cvt' => 'CVT', 'automated' => 'Automatizado'];

    public const BODIES = [
        'car' => ['hatch' => 'Hatch', 'sedan' => 'Sedã', 'suv' => 'SUV', 'pickup' => 'Picape', 'minivan' => 'Minivan', 'wagon' => 'Perua', 'coupe' => 'Cupê', 'convertible' => 'Conversível'],
        'motorcycle' => ['street' => 'Street', 'trail' => 'Trail', 'scooter' => 'Scooter', 'sport' => 'Esportiva', 'custom' => 'Custom', 'touring' => 'Touring', 'cub' => 'Cub (Biz/Pop)'],
        'truck' => ['light' => 'Leve', 'medium' => 'Médio', 'heavy' => 'Pesado', 'tractor' => 'Cavalo mecânico'],
        'van' => ['van' => 'Van', 'cargo' => 'Furgão', 'minibus' => 'Micro-ônibus', 'pickup' => 'Picape'],
    ];

    public const COLORS = [
        'white' => 'Branco', 'black' => 'Preto', 'silver' => 'Prata', 'gray' => 'Cinza', 'red' => 'Vermelho', 'blue' => 'Azul',
        'green' => 'Verde', 'yellow' => 'Amarelo', 'brown' => 'Marrom', 'beige' => 'Bege', 'orange' => 'Laranja', 'other' => 'Outra',
    ];

    public const FEATURES = [
        'air' => 'Ar-condicionado', 'power_steering' => 'Direção hidráulica/elétrica', 'power_windows' => 'Vidros elétricos', 'locks' => 'Travas elétricas',
        'airbag' => 'Airbag', 'abs' => 'Freio ABS', 'multimedia' => 'Central multimídia', 'carplay' => 'Android Auto/CarPlay', 'rear_camera' => 'Câmera de ré',
        'parking_sensor' => 'Sensor de estacionamento', 'alloy_wheels' => 'Rodas de liga leve', 'leather' => 'Bancos de couro', 'sunroof' => 'Teto solar',
        'cruise' => 'Piloto automático', 'traction_4x4' => 'Tração 4x4', 'start_stop' => 'Start-stop', 'alarm' => 'Alarme', 'tow_hitch' => 'Engate',
        'abs_moto' => 'ABS (moto)', 'injection' => 'Injeção eletrônica', 'electric_start' => 'Partida elétrica', 'trunk_moto' => 'Baú',
    ];

    /** Histórico DECLARADO pelo anunciante (a página sempre mostra "declarado pelo anunciante"). */
    public const HISTORY = [
        'single_owner' => 'Único dono', 'ipva_paid' => 'IPVA pago', 'licensed' => 'Licenciado', 'dealer_service' => 'Revisões em concessionária',
        'manual_key' => 'Manual e chave reserva', 'warranty' => 'Na garantia', 'no_debts' => 'Sem multas ou débitos', 'adapted' => 'Adaptado para PCD',
        'auction' => 'Veio de leilão', 'salvage' => 'Recuperado de sinistro', 'financed' => 'Ainda financiado (com alienação)',
    ];

    /** Itens de histórico que exigem aviso visível na página. */
    public const HISTORY_WARNINGS = ['auction', 'salvage', 'financed'];

    public const ADVERTISER_KINDS = ['private' => 'Particular', 'dealer' => 'Revenda / loja'];

    public const REPORT_REASONS = [
        'scam' => 'Golpe ou anúncio falso', 'wrong_info' => 'Informação errada (ano, km, preço)', 'hidden_history' => 'Escondeu leilão/sinistro/débito',
        'sold' => 'Já foi vendido', 'duplicate' => 'Anúncio repetido', 'offensive' => 'Conteúdo ofensivo', 'other' => 'Outro',
    ];

    /** Veículo irregular: nunca pode ser anunciado. */
    private const PROHIBITED = [
        'clonado', 'clonada', 'dublê', 'duble', 'sem documento', 'sem documentação', 'sem doc', 'chassi raspado', 'chassi remarcado', 'motor raspado',
        'placa fria', 'doc de outro', 'documento de outro', 'sem procedência', 'sem procedencia', 'roubado', 'furtado', 'cabrito', 'paraguaio sem',
    ];

    /** Frases típicas de golpe na venda de veículos: mandam o anúncio para análise. */
    private const SCAM_SIGNS = [
        'pix antecipado', 'sinal para reservar', 'sinal pra reservar', 'depósito antecipado', 'deposito antecipado', 'estou viajando', 'to viajando',
        'estou fora da cidade', 'não posso mostrar', 'nao posso mostrar', 'urgente abaixo da fipe', 'muito abaixo da fipe', 'transfiro depois',
        'intermediário', 'intermediario', 'pagamento para terceiro', 'conta de terceiro', 'herança', 'heranca', 'militar transferido',
    ];

    private const MENTIONS_AUCTION = ['leilão', 'leilao', 'leiloado', 'leiloada'];

    private const MENTIONS_SALVAGE = ['sinistro', 'sinistrado', 'recuperado de', 'perda total', 'remontado'];

    private static function has(string $text, array $words): ?string
    {
        foreach ($words as $w) {
            if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($w, '/').'(?![\p{L}\p{N}])/u', $text)) {
                return $w;
            }
        }

        return null;
    }

    private static function norm(?string ...$parts): string
    {
        return mb_strtolower(implode(' ', array_filter($parts)));
    }

    /** Bloqueio (com explicação) ou null. */
    public static function block(?string $title, ?string $description, array $history): ?array
    {
        $text = self::norm($title, $description);
        if (self::has($text, self::PROHIBITED)) {
            return ['code' => 'prohibited', 'message' => 'Veículo sem documentação regular, clonado, roubado ou com chassi/motor adulterado não pode ser anunciado.'];
        }
        // "não é de leilão", "sem sinistro", "nunca teve passagem por leilão" não contam como menção
        $plain = preg_replace('/(?<![\p{L}])(não|nao|nunca|sem|zero)\s+(é\s+|e\s+|foi\s+|teve\s+|tem\s+)?(de\s+|por\s+|passagem\s+(de|por|em)\s+|histórico\s+de\s+)?(leil[ãa]o|leiload[oa]|sinistro|sinistrado)/u', ' ', $text);
        if (self::has($plain, self::MENTIONS_AUCTION) && ! in_array('auction', $history, true)) {
            return ['code' => 'history_required', 'message' => 'O texto fala em leilão: marque "Veio de leilão" no histórico do veículo. Esconder isso é proibido.'];
        }
        if (self::has($plain, self::MENTIONS_SALVAGE) && ! in_array('salvage', $history, true)) {
            return ['code' => 'history_required', 'message' => 'O texto fala em sinistro/recuperação: marque "Recuperado de sinistro" no histórico do veículo.'];
        }

        return null;
    }

    /** Motivos para análise antes de publicar (lista vazia = vai direto ao ar). */
    public static function reviewReasons(?string $title, ?string $description, bool $firstListing, bool $newAccount, ?float $medianRatio): array
    {
        $text = self::norm($title, $description);
        $r = [];
        if ($w = self::has($text, self::SCAM_SIGNS)) {
            $r[] = "sinal de golpe: \"{$w}\"";
        }
        if (preg_match('~https?://|www\.|wa\.me|bit\.ly~i', $text)) {
            $r[] = 'link externo no texto';
        }
        if (preg_match('/(?<!\d)(\(?\d{2}\)?\s?9?\d{4}[-\s]?\d{4})(?!\d)/', $text)) {
            $r[] = 'telefone no texto (o contato é pelo portal)';
        }
        if ($firstListing) {
            $r[] = 'primeiro anúncio do anunciante';
        }
        if ($newAccount && $medianRatio !== null && $medianRatio < 0.8) {
            $r[] = 'conta nova com preço abaixo dos anúncios parecidos';
        }
        if ($medianRatio !== null && $medianRatio < (float) config('onibus.carangos.below_median_ratio', 0.6)) {
            $r[] = 'preço muito abaixo dos anúncios parecidos ('.round($medianRatio * 100).'% da mediana)';
        }

        return $r;
    }

    /** CNPJ: só dígitos, com os dois dígitos verificadores conferidos. */
    /** CPF com dígitos verificadores corretos (sequências repetidas são recusadas). */
    public static function validCpf(?string $cpf): bool
    {
        $c = preg_replace('/\D+/', '', (string) $cpf);
        if (strlen($c) !== 11 || preg_match('/^(\d)\1{10}$/', $c)) {
            return false;
        }
        foreach ([9, 10] as $n) {
            $s = 0;
            for ($i = 0; $i < $n; $i++) {
                $s += (int) $c[$i] * ($n + 1 - $i);
            }
            $d = ($s * 10) % 11 % 10;
            if ((int) $c[$n] !== $d) {
                return false;
            }
        }

        return true;
    }

    /** CPF mascarado para mostrar ao dono: ***.456.789-** */
    public static function maskCpf(?string $cpf): ?string
    {
        $c = preg_replace('/\D+/', '', (string) $cpf);

        return strlen($c) === 11 ? '***.'.substr($c, 3, 3).'.'.substr($c, 6, 3).'-**' : null;
    }

    public static function validCnpj(?string $cnpj): bool
    {
        $c = preg_replace('/\D+/', '', (string) $cnpj);
        if (strlen($c) !== 14 || preg_match('/^(\d)\1{13}$/', $c)) {
            return false;
        }
        foreach ([12, 13] as $n) {
            $w = $n === 12 ? [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2] : [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
            $s = 0;
            for ($i = 0; $i < $n; $i++) {
                $s += (int) $c[$i] * $w[$i];
            }
            $d = $s % 11 < 2 ? 0 : 11 - $s % 11;
            if ((int) $c[$n] !== $d) {
                return false;
            }
        }

        return true;
    }

    /** Placa brasileira (antiga AAA9999 ou Mercosul AAA9A99), normalizada. */
    public static function normalizePlate(?string $plate): ?string
    {
        $p = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $plate));

        return preg_match('/^[A-Z]{3}\d[A-Z0-9]\d{2}$/', $p) ? $p : null;
    }

    public static function title(string $brand, string $model, ?string $version, int $yearModel): string
    {
        return Str::limit(trim("{$brand} {$model} ".($version ?? '')." {$yearModel}"), 120, '');
    }
}
