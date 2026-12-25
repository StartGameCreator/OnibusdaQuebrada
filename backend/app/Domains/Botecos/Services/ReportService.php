<?php

namespace App\Domains\Botecos\Services;

use App\Domains\Botecos\Engine\Scoring;
use App\Domains\Botecos\Models\Award;
use App\Domains\Botecos\Models\Edition;
use App\Domains\Botecos\Models\Entry;
use App\Domains\Botecos\Models\Evaluation;
use App\Domains\Botecos\Models\Place;
use App\Domains\Botecos\Support\BtCatalog;
use Illuminate\Support\Facades\DB;

/** Planilhas CSV do Botecos (ponto e vírgula e UTF-8 com BOM, para abrir direto no Excel em português). */
class ReportService
{
    /** tipo => [rótulo, permissão, precisa de edição] */
    public const REPORTS = [
        'estabelecimentos' => ['Estabelecimentos cadastrados', 'reports', false],
        'numeros' => ['Visitas e cliques por estabelecimento', 'reports', false],
        'municipios' => ['Indicadores por município', 'region', false],
        'inscricoes' => ['Inscrições do concurso', 'contest', true],
        'avaliacoes' => ['Fichas dos jurados (interno)', 'contest', true],
        'classificacao' => ['Classificação', 'contest', true],
        'premios' => ['Prêmios e entregas', 'contest', true],
    ];

    public function __construct(private readonly ContestService $contest, private readonly RegionService $region) {}

    /** @param int[]|null $cities municípios de quem pediu (null = todos) */
    public function csv(string $type, ?array $cities, ?Edition $e, int $days): string
    {
        $rows = match ($type) {
            'estabelecimentos' => $this->places(), 'numeros' => $this->metrics($days), 'municipios' => $this->cities($cities, $e, $days), 'inscricoes' => $this->entries($e),
            'avaliacoes' => $this->evaluations($e), 'classificacao' => $this->ranking($e), 'premios' => $this->awards($e),
        };
        $h = fopen('php://temp', 'r+');
        fwrite($h, "\xEF\xBB\xBF");
        foreach ($rows as $row) {
            fputcsv($h, array_map([self::class, 'safe'], $row), ';', '"', '');
        }
        rewind($h);

        return (string) stream_get_contents($h);
    }

    /** Texto do usuário nunca vira fórmula na planilha. */
    public static function safe(mixed $v): string
    {
        $s = is_bool($v) ? ($v ? 'Sim' : 'Não') : (string) $v;

        return ! is_int($v) && preg_match('/^[=+\-@\t\r]/', $s) ? "'{$s}" : $s;
    }

    private static function score(?int $c): string
    {
        return $c === null ? '' : number_format($c / 100, 2, ',', '');
    }

    private static function when($d): string
    {
        return $d ? $d->copy()->tz((string) config('onibus.botecos.timezone', 'America/Sao_Paulo'))->format('d/m/Y H:i') : '';
    }

    private function places(): iterable
    {
        yield ['Nome', 'Categoria', 'Bairro', 'Região', 'Cidade', 'UF', 'Situação', 'Delivery', 'Fotos', 'Itens no cardápio', 'Plano', 'Publicado em', 'Página'];
        foreach (Place::with([...BtView::CARD_WITH, 'plan'])->withCount(['photos', 'menu'])->orderBy('name')->get() as $p) {
            yield [$p->name, $p->category?->name, $p->neighborhood, $p->region?->name, $p->municipality?->name, $p->municipality?->uf, BtCatalog::STATUS[$p->status], $p->delivery, $p->photos_count, $p->menu_count, $p->plan?->name,
                self::when($p->published_at), BtView::site("/estabelecimento/{$p->slug}")];
        }
    }

    private function metrics(int $days): iterable
    {
        yield ['Estabelecimento', 'Bairro', "Visitas ({$days} dias)", 'Cliques no WhatsApp', 'Cliques no mapa', 'Cliques em redes sociais'];
        $sum = DB::table('bt_metrics')->where('day', '>=', now()->subDays($days - 1)->format('Y-m-d'))->selectRaw('place_id, sum(views) as views, sum(whatsapp) as whatsapp, sum(maps) as maps, sum(social) as social')->groupBy('place_id')->get()->keyBy('place_id');
        foreach (Place::where('status', 'published')->orderBy('name')->get(['id', 'name', 'neighborhood']) as $p) {
            $m = $sum[$p->id] ?? null;
            yield [$p->name, $p->neighborhood, (int) ($m->views ?? 0), (int) ($m->whatsapp ?? 0), (int) ($m->maps ?? 0), (int) ($m->social ?? 0)];
        }
    }

    private function cities(?array $scope, ?Edition $e, int $days): iterable
    {
        $d = $this->region->indicators($scope, $days, $e?->id);
        yield ['Município', 'Estabelecimentos publicados', 'Aguardando análise', 'Bairros com estabelecimento', 'Participantes do concurso', 'Visitas de jurados feitas', 'Visitas de jurados marcadas', 'Avaliações válidas', "Visualizações ({$days} dias)", 'Cliques no WhatsApp', 'Cliques no mapa'];
        foreach ([...$d['cities'], ['name' => 'Total'] + $d['totals']] as $c) {
            yield [$c['name'], $c['places'], $c['pending'], $c['neighborhoods'], $c['participants'], $c['visits_done'], $c['visits_open'], $c['evaluations'], $c['views'], $c['whatsapp'], $c['maps']];
        }
        yield [];
        yield ['Mais acessados', 'Município', 'Bairro', 'Visualizações', 'Cliques no WhatsApp'];
        foreach ($d['top'] as $t) {
            yield [$t['name'], $t['city'], $t['neighborhood'], $t['views'], $t['whatsapp']];
        }
    }

    private function entries(Edition $e): iterable
    {
        yield ['Código', 'Estabelecimento', 'Bairro', 'Município', 'Categoria', 'Prato', 'Preço do prato', 'Situação', 'Motivo', 'Inscrito em', 'Visitas marcadas', 'Visitas feitas'];
        $status = ['pending' => 'Em análise', 'approved' => 'Aprovada', 'rejected' => 'Recusada', 'withdrawn' => 'Desistiu'];
        foreach (Entry::with('place.municipality', 'category')->withCount(['visits', 'visits as done_count' => fn ($q) => $q->where('status', 'done')])->where('edition_id', $e->id)->orderBy('id')->get() as $x) {
            yield [$x->code, $x->place?->name, $x->place?->neighborhood, $x->place?->municipality?->name, $x->category?->name, $x->dish_name, $x->dish_price_cents === null ? '' : number_format($x->dish_price_cents / 100, 2, ',', ''), $status[$x->status], $x->review_note,
                self::when($x->created_at), $x->visits_count, $x->done_count];
        }
    }

    private function evaluations(Edition $e): iterable
    {
        $labels = [];
        foreach (Scoring::CRITERIA as [$c, $items]) {
            foreach ($items as $k => $l) {
                $labels[$k] = "{$c}: {$l}";
            }
        }
        yield ['Ficha', 'Jurado', 'Estabelecimento', 'Prato', 'Data da visita', 'Enviada em', 'Distância do endereço (m)', ...array_values($labels), 'Média da ficha', 'Comentário', 'Situação', 'Motivo da anulação', 'Código de integridade'];
        foreach (Evaluation::with('juror', 'entry.place')->where('edition_id', $e->id)->orderBy('id')->get() as $x) {
            yield [$x->id, $x->juror?->name, $x->entry?->place?->name, $x->entry?->dish_name, self::when($x->visited_at), self::when($x->submitted_at), $x->distance_m,
                ...array_map(fn ($k) => number_format(($x->scores[$k] ?? 0) / 10, 1, ',', ''), array_keys($labels)), self::score($x->score), $x->comment, $x->voided_at ? 'Anulada' : 'Válida', $x->void_reason, $x->hash];
        }
    }

    private function ranking(Edition $e): iterable
    {
        yield ['Posição geral', 'Posição na categoria', 'Posição no município', 'Município', 'Estabelecimento', 'Categoria', 'Prato', 'Média geral', ...array_map(fn ($c) => $c[0], array_values(Scoring::CRITERIA)), 'Visitas', 'Desempate usado'];
        ['rows' => $rows, 'waiting' => $waiting] = $this->contest->ranking($e);
        foreach ($rows as $r) {
            yield [$r['position'], $r['category_position'], $r['city_position'], $r['entry']->place?->municipality?->name, $r['entry']->place?->name, $r['entry']->category?->name, $r['entry']->dish_name, self::score($r['total']), ...array_map([self::class, 'score'], array_values($r['criteria'])), $r['visits'],
                $r['tiebreak'] ? Scoring::TIEBREAKERS[$r['tiebreak']] : ($r['tied'] ? 'Empate' : '')];
        }
        foreach ($waiting as $x) {
            yield ['', '', '', $x->place?->municipality?->name, $x->place?->name, $x->category?->name, $x->dish_name, 'Sem visitas suficientes'];
        }
    }

    private function awards(Edition $e): iterable
    {
        yield ['Código', 'Prêmio', 'Tipo', 'Posição', 'Estabelecimento', 'Prato', 'Patrocinador', 'Condições', 'Situação', 'Entregue em', 'Observação'];
        foreach (Award::with('prize.sponsor', 'entry.place')->where('edition_id', $e->id)->orderBy('id')->get() as $a) {
            yield [$a->code, $a->title, BtCatalog::PRIZE_KINDS[$a->prize?->kind] ?? '', $a->prize?->place_position, $a->entry?->place?->name, $a->entry?->dish_name, $a->prize?->sponsor?->name, $a->prize?->conditions,
                $a->status === 'delivered' ? 'Entregue' : 'A entregar', self::when($a->delivered_at), $a->delivery_note];
        }
    }
}
