<?php

namespace App\Domains\Culture\Support;

use Illuminate\Support\Str;

/** Listas fechadas, plataformas permitidas (com players embutidos) e regras de conteúdo da Cultura da Quebrada. */
final class CultureCatalog
{
    /**
     * Segmento cultural: valores da lista fixa "Segmento cultural da atividade" do padrão de dados
     * da Política Nacional Aldir Blanc (MinC/SNIIC), na mesma redação. Não altere os rótulos.
     */
    public const SEGMENTS = [
        'arq_design_moda' => 'Arquitetura, Design, Moda e Serviços Criativos',
        'cultura_digital' => 'Arte e Cultura Digital',
        'artes_visuais' => 'Artes Visuais',
        'artesanato' => 'Artesanato',
        'audiovisual' => 'Audiovisual, Mídias Interativas',
        'capoeira' => 'Capoeira',
        'festas_populares' => 'Carnaval, Festejos Juninos e Festas Populares',
        'circo' => 'Circo',
        'cultura_alimentar' => 'Cultura Alimentar',
        'cultura_def' => 'Cultura DEF',
        'cultura_lgbtqiapn' => 'Cultura LGBTQIAPN+',
        'cultura_nerd_games' => 'Cultura Nerd e Jogos Eletrônicos',
        'cultura_urbana' => 'Cultura Urbana',
        'culturas_indigenas' => 'Culturas Indígenas',
        'culturas_perifericas' => 'Culturas Periféricas',
        'matriz_africana' => 'Culturas Tradicionais de Matriz Africana',
        'trad_populares' => 'Culturas Tradicionais e Populares',
        'danca' => 'Dança',
        'hip_hop' => 'Hip-Hop',
        'humanidades' => 'Humanidades',
        'livro_leitura' => 'Livro, Leitura e Literatura',
        'memoria_museus' => 'Memória e Museus',
        'musica' => 'Música',
        'patrimonio_imaterial' => 'Patrimônio Cultural Imaterial',
        'patrimonio_material' => 'Patrimônio Cultural Material',
        'performance' => 'Performance',
        'producao' => 'Produção',
        'areas_tecnicas' => 'Áreas Técnicas da Cultura',
        'teatro' => 'Teatro',
        'nao_especifico' => 'Atividade não voltada para segmento cultural específico',
        'outros' => 'Outros',
    ];

    /** Atuação (ocupação) do agente cultural. Lista da Daquebrada, agrupada pelos segmentos acima. */
    public const KINDS = [
        // Música
        'band' => 'Banda', 'musician' => 'Músico(a) / instrumentista', 'singer' => 'Cantor(a)', 'composer' => 'Compositor(a)', 'conductor' => 'Regente / maestro(a)',
        'dj' => 'DJ', 'producer' => 'Produtor(a) musical / beatmaker', 'luthier' => 'Luthier',
        // Hip-hop e cultura urbana
        'mc' => 'MC / rapper', 'breaker' => 'B-boy / B-girl (breaking)', 'graffiti' => 'Grafiteiro(a)',
        // Artes visuais
        'visual_artist' => 'Artista plástico(a) / visual', 'photographer' => 'Fotógrafo(a)', 'illustrator' => 'Ilustrador(a) / quadrinista', 'sculptor' => 'Escultor(a)', 'tattoo' => 'Tatuador(a)',
        // Artesanato
        'artisan' => 'Artesão(ã)', 'ceramist' => 'Ceramista', 'embroiderer' => 'Bordadeira / rendeira / crocheteira',
        // Artes cênicas e performance
        'theater' => 'Ator / atriz / teatro', 'circus' => 'Artista circense / palhaço(a)', 'dancer' => 'Bailarino(a) / dançarino(a)', 'performer' => 'Performer',
        // Audiovisual e digital
        'filmmaker' => 'Cineasta / diretor(a)', 'videomaker' => 'Videomaker / editor(a)', 'digital_artist' => 'Artista digital', 'game_dev' => 'Desenvolvedor(a) de jogos',
        // Livro, leitura e literatura
        'poet' => 'Poeta / slammer', 'writer' => 'Escritor(a)', 'cordel' => 'Cordelista / repentista', 'storyteller' => 'Contador(a) de histórias', 'reading_mediator' => 'Mediador(a) de leitura',
        // Culturas populares, tradicionais e festas
        'capoeira' => 'Capoeirista / mestre de capoeira', 'popular_master' => 'Mestre(a) de cultura popular', 'folk_group' => 'Grupo de cultura popular (folia, boi, reisado…)',
        'carnival' => 'Carnaval (bloco, escola, carnavalesco)', 'quadrilha' => 'Quadrilha junina',
        // Outras áreas
        'culinary' => 'Cozinheiro(a) / cultura alimentar', 'designer' => 'Designer', 'fashion' => 'Estilista / moda', 'museum' => 'Museólogo(a) / memória',
        'researcher' => 'Pesquisador(a) / crítico(a) cultural', 'cultural_producer' => 'Produtor(a) cultural', 'cultural_manager' => 'Gestor(a) cultural / de espaço',
        'collective' => 'Coletivo / grupo cultural', 'sound_tech' => 'Técnico(a) de som', 'light_tech' => 'Técnico(a) de luz / cenotécnico(a)',
        'other' => 'Outra atuação',
    ];

    /** Segmento sugerido para cada atuação (a pessoa pode escolher outros). */
    public const KIND_SEGMENT = [
        'band' => 'musica', 'musician' => 'musica', 'singer' => 'musica', 'composer' => 'musica', 'conductor' => 'musica', 'dj' => 'musica', 'producer' => 'musica', 'luthier' => 'musica',
        'mc' => 'hip_hop', 'breaker' => 'hip_hop', 'graffiti' => 'hip_hop',
        'visual_artist' => 'artes_visuais', 'photographer' => 'artes_visuais', 'illustrator' => 'artes_visuais', 'sculptor' => 'artes_visuais', 'tattoo' => 'artes_visuais',
        'artisan' => 'artesanato', 'ceramist' => 'artesanato', 'embroiderer' => 'artesanato',
        'theater' => 'teatro', 'circus' => 'circo', 'dancer' => 'danca', 'performer' => 'performance',
        'filmmaker' => 'audiovisual', 'videomaker' => 'audiovisual', 'digital_artist' => 'cultura_digital', 'game_dev' => 'cultura_nerd_games',
        'poet' => 'livro_leitura', 'writer' => 'livro_leitura', 'cordel' => 'livro_leitura', 'storyteller' => 'livro_leitura', 'reading_mediator' => 'livro_leitura',
        'capoeira' => 'capoeira', 'popular_master' => 'trad_populares', 'folk_group' => 'trad_populares', 'carnival' => 'festas_populares', 'quadrilha' => 'festas_populares',
        'culinary' => 'cultura_alimentar', 'designer' => 'arq_design_moda', 'fashion' => 'arq_design_moda', 'museum' => 'memoria_museus', 'researcher' => 'humanidades',
        'cultural_producer' => 'producao', 'cultural_manager' => 'producao', 'collective' => 'culturas_perifericas', 'sound_tech' => 'areas_tecnicas', 'light_tech' => 'areas_tecnicas',
        'other' => 'outros',
    ];

    /** Atuações que se apresentam ao vivo (cachê e pedido de show). */
    public const PERFORMERS = ['band', 'musician', 'singer', 'conductor', 'dj', 'mc', 'breaker', 'theater', 'circus', 'dancer', 'performer', 'poet', 'cordel', 'storyteller',
        'capoeira', 'folk_group', 'carnival', 'quadrilha', 'collective'];

    public const UF_NAMES = [
        'AC' => 'Acre', 'AL' => 'Alagoas', 'AP' => 'Amapá', 'AM' => 'Amazonas', 'BA' => 'Bahia', 'CE' => 'Ceará', 'DF' => 'Distrito Federal', 'ES' => 'Espírito Santo',
        'GO' => 'Goiás', 'MA' => 'Maranhão', 'MT' => 'Mato Grosso', 'MS' => 'Mato Grosso do Sul', 'MG' => 'Minas Gerais', 'PA' => 'Pará', 'PB' => 'Paraíba', 'PR' => 'Paraná',
        'PE' => 'Pernambuco', 'PI' => 'Piauí', 'RJ' => 'Rio de Janeiro', 'RN' => 'Rio Grande do Norte', 'RS' => 'Rio Grande do Sul', 'RO' => 'Rondônia', 'RR' => 'Roraima',
        'SC' => 'Santa Catarina', 'SP' => 'São Paulo', 'SE' => 'Sergipe', 'TO' => 'Tocantins',
    ];

    public const TAGS = [
        // Música
        'rap' => 'Rap', 'trap' => 'Trap', 'funk' => 'Funk', 'samba' => 'Samba', 'pagode' => 'Pagode', 'forro' => 'Forró', 'piseiro' => 'Piseiro',
        'sertanejo' => 'Sertanejo', 'mpb' => 'MPB', 'rock' => 'Rock', 'metal' => 'Metal', 'punk' => 'Punk / hardcore', 'reggae' => 'Reggae', 'gospel' => 'Gospel',
        'eletronica' => 'Eletrônica', 'brega' => 'Brega / arrocha', 'choro' => 'Choro', 'jazz' => 'Jazz / instrumental', 'pop' => 'Pop', 'axe' => 'Axé', 'repente' => 'Repente / cordel',
        // Artes visuais e artesanato
        'pintura' => 'Pintura', 'grafite' => 'Grafite', 'escultura' => 'Escultura', 'ceramica' => 'Cerâmica', 'madeira' => 'Madeira', 'bordado' => 'Bordado / costura',
        'croche' => 'Crochê / tricô', 'reciclagem' => 'Arte com reciclados', 'bijuteria' => 'Bijuteria / acessórios', 'xilogravura' => 'Xilogravura / gravura',
        'tatuagem' => 'Tatuagem', 'ilustracao' => 'Ilustração / HQ', 'fotografia' => 'Fotografia', 'audiovisual' => 'Audiovisual / clipe',
        // Corpo e palavra
        'breaking' => 'Breaking', 'danca_urbana' => 'Dança urbana', 'capoeira' => 'Capoeira', 'slam' => 'Slam / poesia falada', 'literatura' => 'Literatura', 'circo' => 'Circo',
    ];

    /** Plataforma => [rótulo, tipo, hosts permitidos]. */
    public const PLATFORMS = [
        'instagram' => ['Instagram', 'social', ['instagram.com']], 'tiktok' => ['TikTok', 'social', ['tiktok.com']], 'facebook' => ['Facebook', 'social', ['facebook.com', 'fb.com']],
        'x' => ['X (Twitter)', 'social', ['x.com', 'twitter.com']], 'threads' => ['Threads', 'social', ['threads.net', 'threads.com']], 'kwai' => ['Kwai', 'social', ['kwai.com']],
        'youtube' => ['YouTube', 'video', ['youtube.com', 'youtu.be']], 'vimeo' => ['Vimeo', 'video', ['vimeo.com']],
        'spotify' => ['Spotify', 'music', ['open.spotify.com']], 'deezer' => ['Deezer', 'music', ['deezer.com', 'deezer.page.link']], 'apple_music' => ['Apple Music', 'music', ['music.apple.com']],
        'youtube_music' => ['YouTube Music', 'music', ['music.youtube.com']], 'soundcloud' => ['SoundCloud', 'music', ['soundcloud.com', 'on.soundcloud.com']],
        'bandcamp' => ['Bandcamp', 'music', ['bandcamp.com']], 'amazon_music' => ['Amazon Music', 'music', ['music.amazon.com', 'music.amazon.com.br']],
        'tidal' => ['Tidal', 'music', ['tidal.com']], 'audiomack' => ['Audiomack', 'music', ['audiomack.com']],
        'behance' => ['Behance', 'portfolio', ['behance.net']], 'site' => ['Site oficial', 'site', []],
    ];

    public const EVENT_TYPES = ['bar' => 'Bar / restaurante', 'party' => 'Festa particular', 'wedding' => 'Casamento', 'corporate' => 'Evento de empresa', 'festival' => 'Festival / show',
        'community' => 'Evento comunitário / escola / igreja', 'public' => 'Evento público / prefeitura / RA', 'other' => 'Outro'];

    public const REPORT_REASONS = ['spam' => 'Spam ou propaganda', 'hate' => 'Discurso de ódio / preconceito', 'harassment' => 'Assédio ou ameaça', 'violence' => 'Violência',
        'sexual' => 'Conteúdo sexual', 'minor' => 'Exposição de criança ou adolescente', 'fake' => 'Perfil falso / se passando por outro', 'copyright' => 'Usa obra de outra pessoa', 'scam' => 'Golpe', 'other' => 'Outro'];

    public const PROGRAMS = [
        'pnab' => 'Política Nacional Aldir Blanc (PNAB) — editais do DF e dos municípios',
        'fac_df' => 'Fundo de Apoio à Cultura do DF (FAC)',
        'lic_df' => 'Lei de Incentivo à Cultura do DF (LIC, incentivo fiscal)',
        'rouanet' => 'Lei Rouanet (Lei federal nº 8.313/1991)',
        'municipal' => 'Edital municipal (Entorno)',
        'private' => 'Edital de empresa / instituto / fundação',
        'other' => 'Outro',
    ];

    /** Área do projeto: mesmo vocabulário de segmentos (padrão PNAB/MinC). */
    public const AREAS = self::SEGMENTS;

    public const BUDGET_CATEGORIES = ['pre' => 'Pré-produção', 'production' => 'Produção / execução', 'communication' => 'Divulgação e comunicação', 'accessibility' => 'Acessibilidade',
        'admin' => 'Custos administrativos', 'taxes' => 'Impostos e encargos', 'other' => 'Outros'];

    public const PROJECT_STATUSES = ['draft' => 'Rascunho', 'advising' => 'Em assessoria', 'ready' => 'Pronto para inscrever', 'submitted' => 'Inscrito', 'approved' => 'Aprovado',
        'not_approved' => 'Não aprovado', 'archived' => 'Arquivado'];

    public const ADVISORY_STAGES = ['diagnosis' => 'Diagnóstico e escolha do edital', 'writing' => 'Escrita do projeto', 'budget' => 'Orçamento e cronograma', 'documents' => 'Documentos e cadastro',
        'review' => 'Revisão final', 'submission' => 'Inscrição', 'execution' => 'Execução', 'accountability' => 'Prestação de contas'];

    /** Documentos que costumam ser pedidos. Lista de apoio: o que vale é o edital. */
    public const CHECKLIST = [
        'portfolio' => 'Portfólio / currículo artístico com comprovações (fotos, matérias, links)', 'id' => 'Documento de identidade e CPF',
        'address' => 'Comprovante de residência (muitos editais exigem tempo mínimo de moradia)', 'registry' => 'Cadastro de agente cultural exigido pelo edital (no DF, o CEAC para o FAC)',
        'cnpj' => 'CNPJ/MEI, quando o edital pede pessoa jurídica', 'letters' => 'Cartas de anuência de participantes e locais', 'budget_quotes' => 'Orçamentos/cotações dos itens mais caros',
        'accessibility_plan' => 'Plano de acessibilidade', 'certificates' => 'Certidões negativas, quando exigidas',
    ];

    /** Normaliza e confere a URL para a plataforma (https e domínio da lista). Null se não bater. */
    public static function normalizeUrl(string $platform, string $url): ?string
    {
        $url = trim($url);
        if (! preg_match('~^https?://~i', $url)) {
            $url = 'https://'.$url;
        }
        $p = parse_url($url);
        if (! $p || empty($p['host']) || ! isset(self::PLATFORMS[$platform]) || isset($p['user']) || isset($p['pass'])) {
            return null;
        }
        $host = strtolower(preg_replace('/^(www\.|m\.)/', '', $p['host']));
        $hosts = self::PLATFORMS[$platform][2];
        if ($hosts && ! collect($hosts)->contains(fn ($h) => $host === $h || str_ends_with($host, '.'.$h))) {
            return null;
        }
        if (! $hosts && (! str_contains($host, '.') || filter_var($host, FILTER_VALIDATE_IP))) {
            return null;
        }

        return 'https://'.$p['host'].($p['path'] ?? '').(isset($p['query']) ? '?'.$p['query'] : '');
    }

    /** Descobre a plataforma pela URL (para o link de um post). */
    public static function detect(string $url): ?string
    {
        foreach (self::PLATFORMS as $k => [, , $hosts]) {
            if ($hosts && ($n = self::normalizeUrl($k, $url))) {
                // music.youtube.com vence youtube.com
                if ($k === 'youtube' && str_contains($n, 'music.youtube.com')) {
                    continue;
                }

                return $k;
            }
        }

        return null;
    }

    /** Endereço do player oficial embutível (YouTube sem cookies, Spotify, SoundCloud, Deezer, Vimeo). Null se não houver. */
    public static function embed(string $platform, string $url): ?array
    {
        $u = parse_url($url);
        $path = $u['path'] ?? '';
        parse_str($u['query'] ?? '', $q);

        return match ($platform) {
            'youtube' => (function () use ($u, $path, $q) {
                $id = ($u['host'] ?? '') === 'youtu.be' ? ltrim($path, '/') : ($q['v'] ?? (preg_match('~/(?:shorts|embed|live)/([\w-]{11})~', $path, $m) ? $m[1] : null));
                if (! empty($q['list']) && preg_match('/^[\w-]+$/', $q['list']) && ! $id) {
                    return ['src' => 'https://www.youtube-nocookie.com/embed/videoseries?list='.$q['list'], 'ratio' => '16/9', 'height' => null];
                }

                return $id && preg_match('/^[\w-]{11}$/', $id) ? ['src' => "https://www.youtube-nocookie.com/embed/{$id}", 'ratio' => '16/9', 'height' => null] : null;
            })(),
            'spotify' => preg_match('~^/(?:intl-[a-z]+/)?(track|album|playlist|artist|episode|show)/([A-Za-z0-9]+)~', $path, $m)
                ? ['src' => "https://open.spotify.com/embed/{$m[1]}/{$m[2]}", 'ratio' => null, 'height' => in_array($m[1], ['track', 'episode'], true) ? 152 : 352] : null,
            'soundcloud' => ($u['host'] ?? '') !== 'on.soundcloud.com' && substr_count(trim($path, '/'), '/') >= 0 && trim($path, '/') !== ''
                ? ['src' => 'https://w.soundcloud.com/player/?url='.rawurlencode('https://soundcloud.com'.$path).'&color=%23171717&visual=false', 'ratio' => null, 'height' => str_contains($path, '/sets/') ? 352 : 166] : null,
            'deezer' => preg_match('~/(track|album|playlist|artist)/(\d+)~', $path, $m)
                ? ['src' => "https://widget.deezer.com/widget/auto/{$m[1]}/{$m[2]}", 'ratio' => null, 'height' => $m[1] === 'track' ? 150 : 300] : null,
            'vimeo' => preg_match('~^/(\d+)~', $path, $m) ? ['src' => "https://player.vimeo.com/video/{$m[1]}", 'ratio' => '16/9', 'height' => null] : null,
            default => null,
        };
    }

    /** No texto de post/comentário, só links das plataformas da lista (sem encurtador nem site qualquer). */
    public static function textLinksOk(string $text): bool
    {
        preg_match_all('~(?:https?://|www\.)[^\s<>"]+~i', $text, $m);
        foreach ($m[0] as $link) {
            if (! self::detect(rtrim($link, '.,);!?'))) {
                return false;
            }
        }

        return true;
    }

    public static function slug(string $s): string
    {
        $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(Str::ascii($s))), '-');

        return substr($slug, 0, 50) ?: 'artista';
    }
}
