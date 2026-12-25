<?php

namespace App\Domains\Botecos\Services;

use App\Domains\Botecos\Models\Category;
use App\Domains\Botecos\Models\City;
use App\Domains\Botecos\Models\Edition;
use App\Domains\Botecos\Models\Place;
use App\Domains\Botecos\Support\BtCatalog;
use App\Domains\Botecos\Support\BtRegion;
use App\Domains\Events\Models\EvEvent;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Identity\Models\Role;
use App\Domains\Identity\Models\User;
use App\Domains\News\Models\NewsArticle;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Região do Botecos (ADR-101): entradas e páginas das cidades, coordenadores municipais e indicadores por município. */
class RegionService
{
    public function __construct(private readonly ContestService $contest) {}

    // ------------------------------------------------------------------ site

    /** As entradas do início: toda cidade ativa aparece, com ou sem cadastro. */
    public function entrances(): Collection
    {
        $counts = Place::where('status', 'published')->selectRaw('municipality_id, count(*) as n')->groupBy('municipality_id')->pluck('n', 'municipality_id');

        return BtRegion::active()->map(function (City $c) use ($counts) {
            $photo = Place::where('status', 'published')->where('municipality_id', $c->municipality_id)->whereNotNull('cover_path')->orderByDesc('published_at')->orderByDesc('id')->first(['id', 'name', 'cover_path']);

            return BtRegion::card($c) + ['count' => (int) ($counts[$c->municipality_id] ?? 0), 'cover' => BtMedia::url($photo?->cover_path), 'cover_of' => $photo?->name];
        });
    }

    /**
     * Cadastros recentes com uma vaga por cidade em cada rodada, para nenhuma ocupar a vitrine sozinha.
     *
     * @return Collection<int, Place>
     */
    public function fair(int $limit): Collection
    {
        $latest = fn () => Place::with(BtView::CARD_WITH)->where('status', 'published')->orderByDesc('published_at')->orderByDesc('id')->limit($limit);
        $ids = BtRegion::ids();
        $groups = collect($ids)->map(fn ($id) => $latest()->where('municipality_id', $id)->get())
            ->push($latest()->where(fn ($q) => $q->whereNull('municipality_id')->orWhereNotIn('municipality_id', $ids))->get());
        $out = collect();
        for ($i = 0; $i < $limit && $out->count() < $limit; $i++) {
            $out = $out->concat($groups->map(fn ($g) => $g->get($i))->filter()->sortByDesc('published_at'));
        }

        return $out->take($limit)->values();
    }

    public function page(City $c): array
    {
        $base = fn () => Place::with(BtView::CARD_WITH)->where('status', 'published')->where('municipality_id', $c->municipality_id);
        $counts = $base()->withOnly([])->selectRaw('category_id, count(*) as n')->groupBy('category_id')->pluck('n', 'category_id');
        $edition = Edition::with('municipalities:id,name,uf', 'categories')->where('status', '!=', 'draft')->orderByRaw("CASE WHEN status = 'published' THEN 0 ELSE 1 END")->orderByDesc('year')->orderByDesc('id')->get()
            ->first(fn (Edition $e) => $e->cities()->contains('id', $c->municipality_id));
        $board = $edition ? BtView::board($edition, $this->contest) : null;
        $mine = fn ($rows) => $rows->filter(fn ($x) => $x['place']['municipality_id'] === $c->municipality_id)->values();

        return ['city' => BtRegion::card($c) + ['intro' => $c->intro], 'total' => (int) $counts->sum(),
            'categories' => Category::where('active', true)->orderBy('position')->orderBy('name')->get()->map(fn ($x) => ['slug' => $x->slug, 'name' => $x->name, 'icon' => $x->icon, 'count' => (int) ($counts[$x->id] ?? 0)])->where('count', '>', 0)->values(),
            'neighborhoods' => $base()->withOnly([])->whereNotNull('neighborhood')->selectRaw('neighborhood, count(*) as n')->groupBy('neighborhood')->orderBy('neighborhood')->get()->map(fn ($x) => ['name' => $x->neighborhood, 'count' => (int) $x->n]),
            'featured' => $base()->where('featured_until', '>', now())->orderByDesc('featured_until')->limit(8)->get()->map(fn ($p) => BtView::card($p)),
            'recent' => $base()->orderByDesc('published_at')->orderByDesc('id')->limit(8)->get()->map(fn ($p) => BtView::card($p)),
            'contest' => $edition ? BtView::edition($edition) + ['participants' => $mine($board['entries']), 'ranking' => $mine($board['ranking'])->sortBy('city_position')->values()] : null,
            'news' => $this->news($c), 'events' => $this->events($c)];
    }

    /** Reportagens da editoria Gastronomia do portal de notícias, já publicadas pela redação, sobre este município. */
    private function news(City $c): Collection
    {
        $site = rtrim((string) config('onibus.news_frontend_url'), '/');

        return NewsArticle::with('category')->public()->portal('noticias')->where('municipality_id', $c->municipality_id)->whereHas('category', fn ($q) => $q->where('slug', BtRegion::NEWS_CATEGORY))
            ->orderByDesc('published_at')->limit(6)->get()
            ->map(fn (NewsArticle $a) => ['title' => $a->title, 'subtitle' => $a->subtitle, 'cover' => $a->displayImageUrl(), 'url' => "{$site}/materia/{$a->slug}", 'published_at' => $a->published_at?->toIso8601ZuluString(), 'is_sponsored' => $a->is_sponsored]);
    }

    /** Próximos eventos do município na agenda do Eventos da Quebrada. */
    private function events(City $c): Collection
    {
        $site = rtrim((string) config('onibus.eventos_frontend_url'), '/');

        return EvEvent::where('status', 'published')->where('municipality_id', $c->municipality_id)->where('starts_at', '>=', now()->subHours(4))->orderBy('starts_at')->limit(4)->get()
            ->map(fn (EvEvent $e) => ['title' => $e->title, 'venue' => $e->venue, 'starts_at' => $e->starts_at->toIso8601ZuluString(), 'url' => "{$site}/evento/{$e->slug}"]);
    }

    // ------------------------------------------------------------------ cidades e coordenadores

    public function cities(): Collection
    {
        $counts = Place::where('status', 'published')->selectRaw('municipality_id, count(*) as n')->groupBy('municipality_id')->pluck('n', 'municipality_id');

        return City::with('municipality:id,name,uf,center_lat,center_lng')->orderBy('position')->orderBy('id')->get()
            ->map(fn (City $c) => ['id' => $c->id, 'municipality_id' => $c->municipality_id, 'slug' => $c->slug, 'name' => $c->name, 'full_name' => $c->municipality?->name, 'uf' => $c->municipality?->uf, 'intro' => $c->intro, 'active' => $c->active,
                'position' => $c->position, 'places' => (int) ($counts[$c->municipality_id] ?? 0), 'url' => BtView::site("/{$c->slug}")]);
    }

    public function saveCity(array $d, ?City $c): City
    {
        $c ??= new City(['municipality_id' => $d['municipality_id'], 'position' => (int) City::max('position') + 1]);
        $name = BtCatalog::clean($d['name'], 60);
        if (! $name) {
            throw new TrackingException('invalid_name', 'Informe o nome da cidade.', 422);
        }
        if (! $c->exists) {
            $m = $c->municipality;
            $base = BtCatalog::slug($m->name, 'cidade');
            // Nome repetido em outro estado ou endereço que o site já usa ganha a sigla do estado
            $c->slug = in_array($base, BtRegion::RESERVED, true) || City::where('slug', $base)->exists() ? $base.'-'.strtolower((string) $m->uf) : $base;
        }
        $c->fill(['name' => $name, 'intro' => BtCatalog::clean($d['intro'] ?? null, 400), 'active' => $d['active']] + (isset($d['position']) ? ['position' => $d['position']] : []))->save();

        return $c;
    }

    private function links(): Builder
    {
        return DB::table('role_user')->join('roles', 'roles.id', '=', 'role_user.role_id')->where('roles.slug', RoleSlug::BotecoCoordinator->value);
    }

    public function coordinators(): Collection
    {
        return $this->links()->join('users', 'users.id', '=', 'role_user.user_id')->leftJoin('municipalities', 'municipalities.id', '=', 'role_user.municipality_id')->orderBy('municipalities.name')->orderBy('users.name')
            ->get(['role_user.id', 'users.name', 'users.email', 'role_user.municipality_id', 'municipalities.name as city']);
    }

    public function addCoordinator(string $email, int $municipalityId, int $by): User
    {
        $u = User::whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->first();
        if (! $u) {
            throw new TrackingException('user_not_found', 'Nenhuma conta com este e-mail. Peça para a pessoa entrar uma vez com o Google em qualquer site da Daquebrada.', 422);
        }
        if ($this->links()->where('role_user.user_id', $u->id)->where('role_user.municipality_id', $municipalityId)->exists()) {
            throw new TrackingException('already_coordinator', 'Esta pessoa já coordena esta cidade.', 409);
        }
        $u->roles()->attach(Role::where('slug', RoleSlug::BotecoCoordinator->value)->firstOrFail()->id, ['municipality_id' => $municipalityId, 'granted_by' => $by]);

        return $u;
    }

    public function removeCoordinator(int $id): object
    {
        $row = $this->links()->where('role_user.id', $id)->first(['role_user.id', 'role_user.user_id', 'role_user.municipality_id']);
        abort_unless((bool) $row, 404);
        DB::table('role_user')->where('id', $row->id)->delete();

        return $row;
    }

    // ------------------------------------------------------------------ indicadores

    /** @param int[]|null $scope municípios da pessoa (null = a região inteira) */
    public function indicators(?array $scope, int $days, ?int $editionId): array
    {
        $from = Carbon::parse(MetricService::today())->subDays($days - 1)->format('Y-m-d');
        $editionId ??= Edition::where('status', '!=', 'draft')->orderByDesc('year')->orderByDesc('id')->value('id');
        // Uma soma por tabela, sempre agrupada pelo município do estabelecimento
        $by = fn (string $table, string $select, callable $where) => $where(DB::table($table)->join('bt_places', 'bt_places.id', '=', "{$table}.place_id"))
            ->groupBy('bt_places.municipality_id')->selectRaw("bt_places.municipality_id as city, {$select}")->get()->keyBy('city');
        $entry = fn (string $table, string $select, callable $where) => $where(DB::table($table)->join('bt_entries', 'bt_entries.id', '=', "{$table}.entry_id")->join('bt_places', 'bt_places.id', '=', 'bt_entries.place_id')->where("{$table}.edition_id", $editionId))
            ->groupBy('bt_places.municipality_id')->selectRaw("bt_places.municipality_id as city, {$select}")->get()->keyBy('city');
        $places = DB::table('bt_places')->groupBy('municipality_id')->selectRaw("municipality_id as city, sum(CASE WHEN status = 'published' THEN 1 ELSE 0 END) as published, sum(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending, count(distinct CASE WHEN status = 'published' THEN neighborhood END) as hoods")->get()->keyBy('city');
        $entries = $by('bt_entries', 'count(*) as n', fn ($q) => $q->where('bt_entries.edition_id', $editionId)->where('bt_entries.status', 'approved'));
        $visits = $entry('bt_visits', "sum(CASE WHEN bt_visits.status = 'done' THEN 1 ELSE 0 END) as done, sum(CASE WHEN bt_visits.status = 'assigned' THEN 1 ELSE 0 END) as open", fn ($q) => $q);
        $sheets = $entry('bt_evaluations', 'count(*) as n', fn ($q) => $q->whereNull('bt_evaluations.voided_at'));
        $clicks = $by('bt_metrics', 'sum(bt_metrics.views) as views, sum(bt_metrics.whatsapp) as whatsapp, sum(bt_metrics.maps) as maps', fn ($q) => $q->where('bt_metrics.day', '>=', $from));
        $pages = DB::table('bt_page_views')->where('day', '>=', $from)->groupBy('page')->selectRaw('page, sum(views) as n')->pluck('n', 'page');

        $rows = City::with('municipality:id,name,uf')->when($scope !== null, fn ($q) => $q->whereIn('municipality_id', $scope))->orderBy('position')->orderBy('id')->get()->map(function (City $c) use ($places, $entries, $visits, $sheets, $clicks, $pages) {
            $m = $c->municipality_id;
            $n = (int) ($entries[$m]->n ?? 0);
            $ev = (int) ($sheets[$m]->n ?? 0);

            return ['municipality_id' => $m, 'name' => $c->municipality?->name, 'uf' => $c->municipality?->uf, 'active' => $c->active, 'places' => (int) ($places[$m]->published ?? 0), 'pending' => (int) ($places[$m]->pending ?? 0), 'neighborhoods' => (int) ($places[$m]->hoods ?? 0),
                'participants' => $n, 'visits_done' => (int) ($visits[$m]->done ?? 0), 'visits_open' => (int) ($visits[$m]->open ?? 0), 'evaluations' => $ev,
                'page_views' => (int) ($pages["cidade-{$m}"] ?? 0), 'views' => (int) ($clicks[$m]->views ?? 0) + (int) ($pages["cidade-{$m}"] ?? 0), 'whatsapp' => (int) ($clicks[$m]->whatsapp ?? 0), 'maps' => (int) ($clicks[$m]->maps ?? 0)];
        });
        $sum = collect(['places', 'pending', 'neighborhoods', 'participants', 'visits_done', 'visits_open', 'evaluations', 'page_views', 'views', 'whatsapp', 'maps'])->mapWithKeys(fn ($k) => [$k => (int) $rows->sum($k)]);
        $top = DB::table('bt_metrics')->join('bt_places', 'bt_places.id', '=', 'bt_metrics.place_id')->leftJoin('municipalities', 'municipalities.id', '=', 'bt_places.municipality_id')->where('bt_places.status', 'published')->where('bt_metrics.day', '>=', $from)
            ->when($scope !== null, fn ($q) => $q->whereIn('bt_places.municipality_id', $scope))->groupBy('bt_places.id', 'bt_places.name', 'bt_places.slug', 'bt_places.neighborhood', 'municipalities.name')
            ->selectRaw('bt_places.id, bt_places.name, bt_places.slug, bt_places.neighborhood, municipalities.name as city, sum(bt_metrics.views) as views, sum(bt_metrics.whatsapp) as whatsapp')->orderByDesc('views')->orderBy('bt_places.id')->limit(10)->get()
            ->filter(fn ($x) => $x->views > 0)->map(fn ($x) => ['views' => (int) $x->views, 'whatsapp' => (int) $x->whatsapp] + (array) $x)->values();

        return ['days' => $days, 'edition' => $editionId ? Edition::find($editionId)?->only('id', 'name') : null, 'cities' => $rows->all(), 'totals' => $sum->all(), 'top' => $top->all(),
            // Páginas que não são de uma cidade só entram na visão da região inteira
            'pages' => $scope === null ? collect(BtCatalog::PAGES)->map(fn ($label, $k) => ['label' => $label, 'views' => (int) ($pages[$k] ?? 0)])->values()->all() : []];
    }
}
