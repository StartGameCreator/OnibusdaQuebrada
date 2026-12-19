<?php

namespace App\Domains\Pros\Support;

use Illuminate\Support\Str;

/** Listas e regras do Profissionais da Quebrada. */
final class ProCatalog
{
    /**
     * Áreas e serviços (semente; a equipe edita no painel). [slug, nome, ícone, perguntas, [[slug, nome, conselho?], …]]
     * Conselho = registro profissional exigido por lei para anunciar aquele serviço.
     */
    public const TREE = [
        ['reformas', 'Reformas e reparos', 'hammer', 'obra', [
            ['pedreiro', 'Pedreiro'], ['eletricista', 'Eletricista'], ['encanador', 'Encanador'], ['pintor', 'Pintor'], ['gesseiro', 'Gesso e drywall'],
            ['pisos-e-revestimentos', 'Pisos e revestimentos'], ['marceneiro', 'Marceneiro'], ['serralheiro', 'Serralheiro'], ['vidraceiro', 'Vidraceiro'],
            ['telhadista', 'Telhados e calhas'], ['impermeabilizacao', 'Impermeabilização'], ['montador-de-moveis', 'Montador de móveis'], ['marido-de-aluguel', 'Marido de aluguel'],
        ]],
        ['assistencia-tecnica', 'Assistência técnica', 'wrench', 'aparelho', [
            ['conserto-de-celular', 'Conserto de celular'], ['computadores', 'Computadores e notebooks'], ['eletrodomesticos', 'Eletrodomésticos'],
            ['ar-condicionado', 'Ar-condicionado e refrigeração'], ['tv-e-som', 'TV, som e eletrônicos'], ['cameras-e-alarmes', 'Câmeras, alarmes e portões'], ['redes-e-internet', 'Redes e internet'],
        ]],
        ['servicos-domesticos', 'Serviços domésticos', 'sparkles', 'casa', [
            ['diarista', 'Diarista'], ['passadeira', 'Passadeira'], ['cozinheira', 'Cozinheira'], ['baba', 'Babá'], ['cuidador-de-idosos', 'Cuidador de idosos'],
            ['jardineiro', 'Jardinagem e paisagismo'], ['piscineiro', 'Piscineiro'], ['dedetizacao', 'Dedetização e controle de pragas'], ['limpeza-pos-obra', 'Limpeza pós-obra'], ['lavagem-de-estofados', 'Lavagem de sofá e estofados'],
        ]],
        ['beleza', 'Beleza e estética', 'scissors', 'atendimento', [
            ['cabeleireiro', 'Cabeleireiro'], ['barbeiro', 'Barbeiro'], ['manicure', 'Manicure e pedicure'], ['maquiador', 'Maquiagem'], ['sobrancelhas', 'Design de sobrancelhas'],
            ['trancista', 'Tranças'], ['esteticista', 'Estética'], ['depilacao', 'Depilação'], ['cilios', 'Extensão de cílios'],
        ]],
        ['saude-e-bem-estar', 'Saúde e bem-estar', 'heart-pulse', 'atendimento', [
            ['personal-trainer', 'Personal trainer', 'CREF'], ['fisioterapeuta', 'Fisioterapia', 'CREFITO'], ['nutricionista', 'Nutrição', 'CRN'], ['psicologo', 'Psicologia', 'CRP'],
            ['enfermagem-domiciliar', 'Enfermagem domiciliar', 'COREN'], ['fonoaudiologo', 'Fonoaudiologia', 'CRFA'], ['dentista', 'Odontologia', 'CRO'], ['massoterapia', 'Massoterapia'],
        ]],
        ['aulas', 'Aulas e cursos', 'graduation-cap', 'aula', [
            ['reforco-escolar', 'Reforço escolar'], ['idiomas', 'Idiomas'], ['aulas-de-musica', 'Aulas de música'], ['informatica', 'Informática'], ['concursos-e-enem', 'Concursos e Enem'],
            ['aulas-de-danca', 'Aulas de dança'], ['costura-e-artesanato', 'Costura e artesanato'],
        ]],
        ['eventos', 'Eventos e festas', 'party-popper', 'evento', [
            ['fotografo', 'Fotografia'], ['filmagem', 'Filmagem'], ['dj', 'DJ'], ['som-e-iluminacao', 'Som e iluminação'], ['buffet', 'Buffet e salgados'], ['bolos-e-doces', 'Bolos e doces'],
            ['garcom', 'Garçom e copeira'], ['decoracao', 'Decoração de festas'], ['animacao-infantil', 'Animação infantil'], ['bartender', 'Bartender'], ['cerimonialista', 'Cerimonial'], ['musicos', 'Música ao vivo'],
        ]],
        ['tecnologia-e-design', 'Tecnologia e design', 'laptop', 'remoto', [
            ['sites', 'Criação de sites'], ['aplicativos', 'Aplicativos e sistemas'], ['design-grafico', 'Design gráfico'], ['social-media', 'Social media'],
            ['edicao-de-video', 'Edição de vídeo'], ['marketing-digital', 'Marketing digital'], ['suporte-de-ti', 'Suporte de TI'],
        ]],
        ['juridico-e-financeiro', 'Jurídico, contábil e documentos', 'scale', 'consultoria', [
            ['advogado', 'Advocacia', 'OAB'], ['contador', 'Contabilidade', 'CRC'], ['corretor-de-imoveis', 'Corretagem de imóveis', 'CRECI'], ['despachante', 'Despachante'],
            ['mei', 'Abertura e declaração de MEI'], ['imposto-de-renda', 'Declaração de imposto de renda'],
        ]],
        ['automotivo', 'Automotivo', 'car', 'veiculo', [
            ['mecanico', 'Mecânico'], ['eletricista-automotivo', 'Eletricista automotivo'], ['funilaria-e-pintura', 'Funilaria e pintura'], ['borracheiro', 'Borracheiro'],
            ['lava-jato', 'Lava-jato e estética automotiva'], ['guincho', 'Guincho'], ['som-e-insulfilm', 'Som e insulfilm'], ['mecanico-de-motos', 'Mecânico de motos'],
        ]],
        ['transporte', 'Fretes e transporte', 'truck', 'frete', [
            ['fretes-e-carretos', 'Fretes e carretos'], ['mudancas', 'Mudanças'], ['motoboy', 'Motoboy e entregas'], ['transporte-escolar', 'Transporte escolar'], ['motorista-particular', 'Motorista particular'],
        ]],
        ['pets', 'Pets', 'paw-print', 'pet', [
            ['banho-e-tosa', 'Banho e tosa'], ['adestrador', 'Adestramento'], ['passeador', 'Passeador de cães'], ['pet-sitter', 'Pet sitter'], ['veterinario', 'Veterinário', 'CRMV'],
        ]],
        ['moda-e-costura', 'Moda e costura', 'shirt', 'atendimento', [
            ['costureira', 'Costureira e ajustes'], ['alfaiate', 'Alfaiataria'], ['sapateiro', 'Sapateiro'], ['bordado', 'Bordado e personalização'],
        ]],
        ['engenharia-e-arquitetura', 'Engenharia e arquitetura', 'ruler', 'obra', [
            ['engenheiro-civil', 'Engenharia civil', 'CREA'], ['arquiteto', 'Arquitetura', 'CAU'], ['projeto-eletrico', 'Projeto elétrico', 'CREA'], ['topografia', 'Topografia', 'CREA'],
            ['laudos-e-vistorias', 'Laudos e vistorias', 'CREA'], ['design-de-interiores', 'Design de interiores'],
        ]],
    ];

    /** Perguntas do pedido de orçamento, por tipo de área. */
    public const QUESTIONS = [
        'obra' => [['key' => 'imovel', 'label' => 'Tipo de imóvel', 'options' => ['Casa', 'Apartamento', 'Comercial', 'Lote / obra nova']], ['key' => 'material', 'label' => 'Material', 'options' => ['Eu compro o material', 'O profissional compra', 'Ainda não sei']]],
        'aparelho' => [['key' => 'marca', 'label' => 'Marca e modelo', 'text' => true], ['key' => 'onde', 'label' => 'Onde atender', 'options' => ['Na minha casa', 'Levo até o profissional', 'Tanto faz']]],
        'casa' => [['key' => 'frequencia', 'label' => 'Frequência', 'options' => ['Uma vez', 'Toda semana', 'A cada 15 dias', 'Todo mês']], ['key' => 'tamanho', 'label' => 'Tamanho', 'options' => ['1 quarto', '2 quartos', '3 quartos ou mais', 'Comercial']]],
        'atendimento' => [['key' => 'onde', 'label' => 'Onde atender', 'options' => ['Na minha casa', 'No local do profissional', 'Online', 'Tanto faz']], ['key' => 'pessoas', 'label' => 'Quantas pessoas', 'options' => ['1', '2', '3 ou mais']]],
        'aula' => [['key' => 'formato', 'label' => 'Formato', 'options' => ['Presencial', 'Online', 'Tanto faz']], ['key' => 'nivel', 'label' => 'Nível', 'options' => ['Iniciante', 'Intermediário', 'Avançado']]],
        'evento' => [['key' => 'convidados', 'label' => 'Convidados', 'options' => ['Até 30', '31 a 80', '81 a 150', 'Mais de 150']], ['key' => 'data', 'label' => 'Data do evento', 'text' => true]],
        'remoto' => [['key' => 'prazo', 'label' => 'Prazo', 'options' => ['Até 1 semana', 'Até 1 mês', 'Sem pressa']], ['key' => 'formato', 'label' => 'Atendimento', 'options' => ['Online', 'Presencial', 'Tanto faz']]],
        'consultoria' => [['key' => 'para', 'label' => 'Para', 'options' => ['Pessoa física', 'MEI', 'Empresa']], ['key' => 'formato', 'label' => 'Atendimento', 'options' => ['Online', 'Presencial', 'Tanto faz']]],
        'veiculo' => [['key' => 'veiculo', 'label' => 'Veículo (marca, modelo e ano)', 'text' => true], ['key' => 'onde', 'label' => 'Onde atender', 'options' => ['Levo na oficina', 'Atendimento no local', 'Tanto faz']]],
        'frete' => [['key' => 'origem_destino', 'label' => 'De onde para onde', 'text' => true], ['key' => 'volume', 'label' => 'Volume', 'options' => ['Poucos itens', 'Um cômodo', 'Casa inteira']]],
        'pet' => [['key' => 'pet', 'label' => 'Animal e porte', 'options' => ['Cão pequeno', 'Cão médio', 'Cão grande', 'Gato', 'Outro']], ['key' => 'onde', 'label' => 'Onde atender', 'options' => ['Na minha casa', 'No local do profissional', 'Tanto faz']]],
    ];

    /** Conselhos de classe aceitos no cadastro de registro profissional. */
    public const COUNCILS = [
        'CREA' => 'CREA (engenharia e agronomia)', 'CAU' => 'CAU (arquitetura e urbanismo)', 'CRT' => 'CRT (técnicos industriais)', 'OAB' => 'OAB (advocacia)', 'CRC' => 'CRC (contabilidade)',
        'CRECI' => 'CRECI (corretores de imóveis)', 'CRM' => 'CRM (medicina)', 'CRO' => 'CRO (odontologia)', 'CRP' => 'CRP (psicologia)', 'CRN' => 'CRN (nutrição)',
        'CREFITO' => 'CREFITO (fisioterapia e terapia ocupacional)', 'CREF' => 'CREF (educação física)', 'COREN' => 'COREN (enfermagem)', 'CRFA' => 'CRFa (fonoaudiologia)',
        'CRMV' => 'CRMV (medicina veterinária)', 'CRF' => 'CRF (farmácia)', 'OUTRO' => 'Outro conselho',
    ];

    /** Currículo: tipos de certificado (ADR-052). */
    public const CREDENTIAL_TYPES = [
        'certificate' => 'Certificado de curso', 'certification' => 'Certificação profissional', 'diploma' => 'Diploma / formação',
        'technical' => 'Curso técnico', 'nr' => 'NR (norma regulamentadora)', 'award' => 'Prêmio / reconhecimento', 'other' => 'Outro',
    ];

    /** Currículo: tipos de experiência na vida profissional. */
    public const EXPERIENCE_KINDS = [
        'employee' => 'Empregado(a) / carteira assinada', 'self' => 'Autônomo(a)', 'business' => 'Dono(a) de empresa / MEI', 'freelance' => 'Bico / temporário / freelancer',
        'apprentice' => 'Aprendiz / ajudante', 'volunteer' => 'Voluntário(a)', 'education' => 'Estudo / formação',
    ];

    /** Redes sociais aceitas no perfil (só estas plataformas; nada de link solto). [nome, hosts, prefixo para @usuário] */
    public const SOCIALS = [
        'instagram' => ['Instagram', ['instagram.com'], 'https://instagram.com/'],
        'facebook' => ['Facebook', ['facebook.com', 'fb.com'], 'https://facebook.com/'],
        'tiktok' => ['TikTok', ['tiktok.com'], 'https://tiktok.com/@'],
        'youtube' => ['YouTube', ['youtube.com', 'youtu.be'], 'https://youtube.com/@'],
        'linkedin' => ['LinkedIn', ['linkedin.com'], 'https://linkedin.com/in/'],
        'kwai' => ['Kwai', ['kwai.com'], 'https://kwai.com/@'],
        'x' => ['X (Twitter)', ['x.com', 'twitter.com'], 'https://x.com/'],
        'threads' => ['Threads', ['threads.net', 'threads.com'], 'https://threads.net/@'],
        'pinterest' => ['Pinterest', ['pinterest.com', 'br.pinterest.com'], 'https://pinterest.com/'],
        'behance' => ['Behance', ['behance.net'], 'https://behance.net/'],
    ];

    /** Aceita link completo da plataforma ou só o @usuário; devolve a URL https limpa ou null se não for daquela rede. */
    public static function socialUrl(string $platform, string $value): ?string
    {
        $cfg = self::SOCIALS[$platform] ?? null;
        $v = trim($value);
        if (! $cfg || $v === '') {
            return null;
        }
        if (preg_match('/^@?([A-Za-z0-9._-]{2,60})$/', $v, $m)) {
            return $cfg[2].$m[1];
        }
        if (! preg_match('~^https?://~i', $v)) {
            $v = 'https://'.$v;
        }
        $p = parse_url($v);
        $host = strtolower(preg_replace('/^(www\.|m\.|mobile\.|web\.)/', '', (string) ($p['host'] ?? '')) ?? '');
        if (! $host || isset($p['user']) || isset($p['pass'])) {
            return null;
        }
        foreach ($cfg[1] as $h) {
            if ($host === $h || str_ends_with($host, '.'.$h)) {
                $path = preg_replace('~[^A-Za-z0-9._@/%-]~', '', (string) ($p['path'] ?? '')) ?? '';

                return 'https://'.$host.$path;
            }
        }

        return null;
    }

    public const URGENCY = ['today' => 'Hoje ou amanhã', 'week' => 'Nesta semana', 'month' => 'Neste mês', 'flexible' => 'Sem pressa'];

    public const UNITS = ['servico' => 'por serviço', 'hora' => 'por hora', 'diaria' => 'por diária', 'm2' => 'por m²', 'visita' => 'por visita', 'mes' => 'por mês', 'aula' => 'por aula', 'pessoa' => 'por pessoa'];

    public const QUOTE_PRICE_TYPES = ['fixed' => 'Preço fechado', 'from' => 'A partir de', 'hour' => 'Por hora', 'visit' => 'Visita para orçar'];

    public const CRITERIA = ['pontualidade' => 'Pontualidade', 'qualidade' => 'Qualidade do serviço', 'preco' => 'Preço justo', 'comunicacao' => 'Comunicação', 'cuidado' => 'Cuidado e limpeza'];

    public const REPORT_REASONS = ['golpe' => 'Golpe ou pedido de dinheiro adiantado', 'falso' => 'Perfil ou documento falso', 'ilegal' => 'Serviço proibido ou sem registro exigido', 'ofensa' => 'Ofensa, assédio ou discriminação', 'spam' => 'Spam ou propaganda', 'nao_compareceu' => 'Não compareceu / abandonou o serviço', 'outro' => 'Outro motivo'];

    /** Serviços proibidos (texto de pedido, proposta, serviço e perfil). */
    private const BLOCKED = [
        'hackear', 'clonar whatsapp', 'clonar cartao', 'espionar celular', 'rastrear celular de', 'invadir conta', 'documento falso', 'diploma falso', 'cnh sem prova', 'carteira sem exame',
        'atestado medico falso', 'laudo falso', 'limpar nome garantido', 'aprovacao garantida', 'emprestimo sem consulta', 'arma de fogo', 'municao', 'porte de arma', 'droga', 'maconha',
        'acompanhante', 'programa sexual', 'massagem tantrica', 'aborto', 'emagrecedor proibido', 'anabolizante', 'cura garantida', 'pirataria', 'iptv pirata', 'desbloqueio de imei',
    ];

    /** Frases típicas de golpe em mensagens e propostas. */
    private const SCAM = ['pix adiantado', 'pagar adiantado', 'taxa de cadastro', 'taxa de liberacao', 'deposito antecipado', 'sinal por pix antes', 'boleto antecipado', 'paga o material antes no pix'];

    private static function fold(string $s): string
    {
        return ' '.mb_strtolower(Str::ascii($s)).' ';
    }

    public static function blockedTerm(string $text): ?string
    {
        $t = self::fold($text);
        $t = preg_replace('/\b(nao|sem|nunca|jamais)\s+(\w+\s+){0,2}/u', ' ', $t) ?? $t;   // "não faço documento falso" não bloqueia
        foreach (self::BLOCKED as $w) {
            if (preg_match('/(?<![a-z])'.preg_quote($w, '/').'/u', $t)) {
                return $w;
            }
        }

        return null;
    }

    public static function scamTerm(string $text): ?string
    {
        $t = self::fold($text);
        foreach (self::SCAM as $w) {
            if (str_contains($t, $w)) {
                return $w;
            }
        }

        return null;
    }

    public static function hasLink(string $text): bool
    {
        return (bool) preg_match('~(https?://|www\.|\b[a-z0-9-]+\.(com|net|org|io|me|app|br|ly|site|online|xyz)(/|\b))~i', $text);
    }

    public static function digits(string $s): string
    {
        return preg_replace('/\D/', '', $s) ?? '';
    }

    public static function validCpf(string $cpf): bool
    {
        $c = self::digits($cpf);
        if (strlen($c) !== 11 || preg_match('/^(\d)\1{10}$/', $c)) {
            return false;
        }
        for ($t = 9; $t < 11; $t++) {
            $d = 0;
            for ($i = 0; $i < $t; $i++) {
                $d += (int) $c[$i] * (($t + 1) - $i);
            }
            $d = ((10 * $d) % 11) % 10;
            if ((int) $c[$t] !== $d) {
                return false;
            }
        }

        return true;
    }

    public static function validCnpj(string $cnpj): bool
    {
        $c = self::digits($cnpj);
        if (strlen($c) !== 14 || preg_match('/^(\d)\1{13}$/', $c)) {
            return false;
        }
        foreach ([12, 13] as $len) {
            $w = $len === 12 ? [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2] : [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
            $s = 0;
            for ($i = 0; $i < $len; $i++) {
                $s += (int) $c[$i] * $w[$i];
            }
            $d = $s % 11 < 2 ? 0 : 11 - $s % 11;
            if ((int) $c[$len] !== $d) {
                return false;
            }
        }

        return true;
    }

    public static function documentHash(string $digits): string
    {
        return hash_hmac('sha256', 'pro-doc:'.$digits, (string) config('app.key'));
    }

    /** Distância em km entre dois pontos. */
    public static function km(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $r * asin(min(1, sqrt($a)));
    }
}
