<?php

namespace App\Domains\Tv\Support;

use App\Domains\Tv\Models\TvCategory;
use Illuminate\Support\Str;

/** Listas fixas da TV da Quebrada: permissões, situações, classificação e endereços reservados. */
final class TvCatalog
{
    /** Quem faz o quê no painel, além do superadministrador, que faz tudo. */
    public const PERMS = [
        'content' => ['tv_editor', 'tv_contributor'],     // programas, episódios e pessoas (o colaborador só os próprios)
        'schedule' => ['tv_editor'],                      // grade
        'stats' => ['tv_editor'],
        'reports' => ['moderator'],                       // denúncias e pedidos de remoção
        'streams' => [],                                  // transmissões ao vivo
        'layout' => [],                                   // canais, categorias, banners e blocos do início
        'settings' => [],
        'team' => [],
        'audit' => [],
    ];

    public const STATUS = ['draft' => 'Rascunho', 'review' => 'Aguardando aprovação', 'rejected' => 'Devolvido', 'published' => 'Publicado', 'unpublished' => 'Fora do ar'];

    public const STREAM_STATUS = ['scheduled' => 'Programado', 'live' => 'Ao vivo', 'ended' => 'Encerrado', 'cancelled' => 'Cancelado'];

    public const RATINGS = ['L' => 'Livre para todos os públicos', '10' => 'Não recomendado para menores de 10 anos', '12' => 'Não recomendado para menores de 12 anos',
        '14' => 'Não recomendado para menores de 14 anos', '16' => 'Não recomendado para menores de 16 anos', '18' => 'Não recomendado para menores de 18 anos'];

    /** Poder incorporar um vídeo não é autorização: a base do direito de exibição é sempre declarada. */
    public const RIGHTS = ['own' => 'Produção própria da TV', 'authorized' => 'Autorizado pelo dono do conteúdo', 'licensed' => 'Licença ou contrato', 'free' => 'Domínio público ou licença livre'];

    public const REPORT_REASONS = ['copyright' => 'Direito autoral', 'image' => 'Uso da minha imagem ou voz', 'offense' => 'Ofensa ou preconceito', 'violence' => 'Violência ou conteúdo impróprio', 'minor' => 'Expõe criança ou adolescente',
        'false' => 'Informação falsa', 'broken' => 'Vídeo com defeito', 'other' => 'Outro motivo'];

    public const ICONS = ['tv', 'newspaper', 'music', 'party', 'mountain', 'utensils', 'shirt', 'mic', 'film', 'trophy', 'heart', 'book', 'star', 'users', 'camera', 'store'];

    public const BLOCKS = ['hero' => 'Destaque principal (banners)', 'live' => 'Ao vivo', 'featured' => 'Em destaque', 'category' => 'Fileira de canal ou categoria', 'popular' => 'Mais assistidos', 'recent' => 'Adicionados recentemente'];

    /** Primeiros endereços usados pelas telas do tv-web: um canal não pode ter estes nomes (repetidos no nginx). */
    public const RESERVED = ['programa', 'programacao', 'pesquisa', 'minha-tv', 'ao-vivo', 'privacidade', 'auth', 'assets', 'sitemap', 'robots', 'api', 'admin', 'inicio'];

    /** Texto sem HTML e com espaços normais. */
    public static function clean(?string $s, int $max): ?string
    {
        $s = trim((string) preg_replace('/[ \t]+/u', ' ', strip_tags((string) $s)));
        $s = (string) preg_replace("/\n{3,}/", "\n\n", $s);

        return $s === '' ? null : mb_substr($s, 0, $max);
    }

    /** Endereço amigável livre: o nome, ou o nome com -2, -3… @param callable(string): bool $taken */
    public static function slug(string $title, callable $taken, string $fallback = 'programa'): string
    {
        $base = trim(substr(Str::slug($title) ?: $fallback, 0, 100), '-');
        for ($s = $base, $i = 2; $taken($s); $i++) {
            $s = "{$base}-{$i}";
        }

        return $s;
    }

    public static function channelSlugTaken(string $slug): bool
    {
        return in_array($slug, self::RESERVED, true) || TvCategory::where('slug', $slug)->exists();
    }
}
