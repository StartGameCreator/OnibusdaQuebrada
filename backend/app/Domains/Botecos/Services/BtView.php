<?php

namespace App\Domains\Botecos\Services;

use App\Domains\Botecos\Engine\Hours;
use App\Domains\Botecos\Engine\Scoring;
use App\Domains\Botecos\Models\Award;
use App\Domains\Botecos\Models\City;
use App\Domains\Botecos\Models\Edition;
use App\Domains\Botecos\Models\Entry;
use App\Domains\Botecos\Models\MenuItem;
use App\Domains\Botecos\Models\Place;
use App\Domains\Botecos\Models\Prize;
use App\Domains\Botecos\Models\Sponsor;
use App\Domains\Botecos\Support\BtCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Formatos da API. O público nunca recebe dado do responsável, número de WhatsApp, nota de ficha ou comentário de jurado. */
final class BtView
{
    public const CARD_WITH = ['category:id,slug,name,icon', 'municipality:id,name,uf', 'region:id,name'];

    public static function site(string $path = ''): string
    {
        return rtrim((string) config('onibus.botecos_frontend_url'), '/').$path;
    }

    private static function now(): Carbon
    {
        return Carbon::now((string) config('onibus.botecos.timezone', 'America/Sao_Paulo'));
    }

    public static function openStatus(Place $p): ?array
    {
        if (collect($p->hours ?? [])->flatten()->isEmpty()) {
            return null;
        }
        $n = self::now();

        return Hours::status($p->hours, strtolower($n->format('D')), $n->hour * 60 + $n->minute);
    }

    /** Destaque sempre identificado: pago = "Patrocinado"; prêmio do concurso = "Destaque premiado". */
    public static function featured(Place $p): ?string
    {
        return $p->isFeatured() ? ($p->featured_kind === 'prize' ? 'Destaque premiado' : 'Patrocinado') : null;
    }

    public static function card(Place $p, ?float $km = null): array
    {
        $s = self::openStatus($p);

        return ['id' => $p->id, 'slug' => $p->slug, 'name' => $p->name, 'category' => ['slug' => $p->category?->slug, 'name' => $p->category?->name, 'icon' => $p->category?->icon],
            'neighborhood' => $p->neighborhood, 'region' => $p->region?->name, 'city' => $p->municipality?->name, 'uf' => $p->municipality?->uf,
            'logo' => BtMedia::url($p->logo_path), 'cover' => BtMedia::url($p->cover_path), 'open' => $s, 'delivery' => $p->delivery, 'pickup' => $p->pickup,
            'has_whatsapp' => (bool) $p->whatsapp, 'lat' => $p->lat, 'lng' => $p->lng, 'km' => $km === null ? null : round($km, 1), 'featured' => self::featured($p)];
    }

    public static function item(MenuItem $m): array
    {
        return ['id' => $m->id, 'section' => $m->section, 'name' => $m->name, 'description' => $m->description, 'price_cents' => $m->price_cents, 'photo' => BtMedia::url($m->photo_path), 'active' => $m->active];
    }

    /** Página pública. */
    public static function full(Place $p): array
    {
        $entries = Entry::with('edition', 'category', 'awards')->where('place_id', $p->id)->where('status', 'approved')->whereHas('edition', fn ($q) => $q->where('status', '!=', 'draft'))->orderByDesc('id')->get();

        return self::card($p) + ['about' => $p->about, 'address' => $p->address, 'zip' => $p->zip, 'phone' => $p->phone, 'instagram' => $p->instagram, 'facebook' => $p->facebook, 'has_google' => (bool) $p->google_url,
            'hours' => $p->hours, 'payments' => array_map(fn ($k) => BtCatalog::PAYMENTS[$k], array_intersect($p->payments ?? [], array_keys(BtCatalog::PAYMENTS))), 'dine_in' => $p->dine_in, 'delivery_info' => $p->delivery_info,
            'photos' => $p->photos->where('hidden', false)->map(fn ($x) => self::photo($x))->values(),
            'menu' => $p->menu->where('active', true)->map(fn ($m) => self::item($m))->values(),
            'url' => self::site("/estabelecimento/{$p->slug}"), 'city_slug' => City::where('municipality_id', $p->municipality_id)->where('active', true)->value('slug'),
            'contest' => $entries->map(fn (Entry $e) => ['edition' => ['slug' => $e->edition->slug, 'name' => $e->edition->name, 'year' => $e->edition->year], 'category' => $e->category?->name, 'dish' => $e->dish_name,
                'code' => $e->code, 'photo' => BtMedia::url($e->dish_photo_path), 'position' => $e->edition->status === 'finished' ? $e->final_position : null,
                'awards' => $e->edition->status === 'finished' ? $e->awards->map(fn (Award $a) => ['code' => $a->code, 'title' => $a->title])->values() : []])->values()];
    }

    public static function photo($x): array
    {
        return ['id' => $x->id, 'kind' => $x->kind, 'caption' => $x->caption, 'placeholder' => $x->placeholder, 'hidden' => $x->hidden,
            'url' => BtMedia::sized($x->path, $x->widths, 1080), 'thumb' => BtMedia::sized($x->path, $x->widths, 480)];
    }

    /** Painel do dono e da equipe: tudo o que ele preencheu. */
    public static function manage(Place $p, array $missing): array
    {
        return self::card($p) + ['status' => $p->status, 'status_label' => BtCatalog::STATUS[$p->status] ?? $p->status, 'review_note' => $p->review_note, 'missing' => $missing,
            'category_id' => $p->category_id, 'legal_name' => $p->legal_name, 'responsible_name' => $p->responsible_name, 'email' => $p->email, 'phone' => $p->phone, 'whatsapp' => $p->whatsapp, 'about' => $p->about,
            'municipality_id' => $p->municipality_id, 'administrative_region_id' => $p->administrative_region_id, 'address' => $p->address, 'zip' => $p->zip, 'google_url' => $p->google_url,
            'instagram' => $p->instagram, 'facebook' => $p->facebook, 'hours' => $p->hours, 'payments' => $p->payments ?? [], 'dine_in' => $p->dine_in, 'delivery_info' => $p->delivery_info,
            'photos' => $p->photos->map(fn ($x) => self::photo($x))->values(), 'menu' => $p->menu->map(fn ($m) => self::item($m))->values(),
            'plan' => $p->plan?->name, 'featured_until' => $p->isFeatured() ? $p->featured_until->toIso8601String() : null, 'url' => self::site("/estabelecimento/{$p->slug}")];
    }

    // ------------------------------------------------------------------ concurso

    public static function edition(Edition $e): array
    {
        $d = fn (string $k) => $e->{$k}->format('Y-m-d');
        $cities = $e->cities();

        return ['id' => $e->id, 'slug' => $e->slug, 'name' => $e->name, 'year' => $e->year, 'summary' => $e->summary, 'phase' => $e->phase(), 'accepts_entries' => $e->acceptsEntries(),
            'city' => self::cityLabel($cities), 'cities' => $cities->map(fn ($m) => ['id' => $m->id, 'name' => $m->name, 'uf' => $m->uf])->values(), 'all_cities' => $e->municipalities->isEmpty(), 'cover' => BtMedia::url($e->cover_path),
            'entries_from' => $d('entries_from'), 'entries_until' => $d('entries_until'), 'visits_from' => $d('visits_from'), 'visits_until' => $d('visits_until'),
            'results_at' => $e->results_at?->toIso8601String(), 'ranking_public' => self::rankingPublic($e), 'categories' => $e->categories->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values()];
    }

    private static function cityLabel(Collection $cities): ?string
    {
        return $cities->count() > 2 ? $cities->count().' cidades' : ($cities->map(fn ($m) => "{$m->name}/{$m->uf}")->join(' e ') ?: null);
    }

    public static function rankingPublic(Edition $e): bool
    {
        return $e->status === 'finished' || ($e->live_ranking && in_array($e->phase(), ['visits', 'counting'], true));
    }

    public static function editionFull(Edition $e): array
    {
        $w = Scoring::weights($e->weights);

        return self::edition($e) + ['rules' => $e->rules, 'min_visits' => $e->min_visits,
            'criteria' => collect(Scoring::CRITERIA)->map(fn ($c, $k) => ['key' => $k, 'label' => $c[0], 'items' => array_values($c[1]), 'weight' => $w[$k]])->values(),
            'tiebreakers' => array_map(fn ($k) => Scoring::TIEBREAKERS[$k], Scoring::tiebreakers($e->tiebreakers)),
            'prizes' => $e->prizes()->with('category', 'sponsor')->get()->map(fn (Prize $p) => self::prize($p))->values(),
            'sponsors' => self::sponsors($e->id)];
    }

    public static function prize(Prize $p): array
    {
        return ['id' => $p->id, 'title' => $p->title, 'kind' => $p->kind, 'kind_label' => BtCatalog::PRIZE_KINDS[$p->kind] ?? $p->kind, 'description' => $p->description, 'conditions' => $p->conditions,
            'place_position' => $p->place_position, 'per_city' => $p->per_city, 'category' => $p->category?->name, 'sponsor' => $p->sponsor?->name];
    }

    public static function entry(Entry $e): array
    {
        return ['id' => $e->id, 'code' => $e->code, 'category' => $e->category?->name, 'category_id' => $e->edition_category_id, 'dish' => $e->dish_name, 'dish_description' => $e->dish_description,
            'dish_price_cents' => $e->dish_price_cents, 'photo' => BtMedia::url($e->dish_photo_path) ?? BtMedia::url($e->place?->cover_path),
            'place' => ['name' => $e->place?->name, 'slug' => $e->place?->status === 'published' ? $e->place->slug : null, 'neighborhood' => $e->place?->neighborhood, 'city' => $e->place?->municipality?->name, 'municipality_id' => $e->place?->municipality_id]];
    }

    /** Participantes aprovados e, quando a regra da edição deixa, a classificação só com a média geral. */
    public static function board(Edition $e, ContestService $contest): array
    {
        $entries = Entry::with('place.municipality:id,name,uf', 'category', 'awards')->where('edition_id', $e->id)->where('status', 'approved')->get();
        if ($e->status === 'finished') {
            $rows = $entries->whereNotNull('final_position')->sortBy([['final_position', 'asc'], ['id', 'asc']])
                ->map(fn (Entry $x) => ['position' => $x->final_position, 'category_position' => $x->final_category_position, 'city_position' => $x->final_city_position, 'score' => $x->final_score, 'awards' => $x->awards->pluck('title')->values()] + self::entry($x))->values();
        } elseif (self::rankingPublic($e)) {
            $rows = $contest->ranking($e)['rows']->map(fn ($r) => ['position' => $r['position'], 'category_position' => $r['category_position'], 'city_position' => $r['city_position'], 'score' => $r['total'], 'awards' => []] + self::entry($r['entry']))->values();
        } else {
            $rows = collect();
        }

        return ['partial' => $e->status !== 'finished', 'ranking' => $rows, 'entries' => $entries->sortBy(fn ($x) => mb_strtolower((string) $x->place?->name))->map(fn ($x) => self::entry($x))->values()];
    }

    /** @return Builder<Sponsor> patrocinadores no período */
    public static function activeSponsors(): Builder
    {
        $today = self::now()->format('Y-m-d');

        return Sponsor::where('active', true)->where(fn ($q) => $q->whereNull('starts_on')->orWhere('starts_on', '<=', $today))->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $today));
    }

    public static function sponsors(?int $editionId): array
    {
        $order = array_flip(array_keys(BtCatalog::TIERS));

        return self::activeSponsors()->where('edition_id', $editionId)->get()->sortBy(fn ($s) => [$order[$s->tier] ?? 9, $s->position, $s->id])
            ->map(fn (Sponsor $s) => ['id' => $s->id, 'name' => $s->name, 'tier' => $s->tier, 'tier_label' => BtCatalog::TIERS[$s->tier] ?? $s->tier, 'url' => $s->url, 'logo' => BtMedia::url($s->logo_path)])->values()->all();
    }
}
