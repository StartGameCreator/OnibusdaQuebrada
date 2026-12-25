<?php

namespace App\Domains\Botecos\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Botecos\Engine\BtError;
use App\Domains\Botecos\Engine\Scoring;
use App\Domains\Botecos\Models\Award;
use App\Domains\Botecos\Models\Edition;
use App\Domains\Botecos\Models\EditionCategory;
use App\Domains\Botecos\Models\Entry;
use App\Domains\Botecos\Models\Evaluation;
use App\Domains\Botecos\Models\Juror;
use App\Domains\Botecos\Models\Place;
use App\Domains\Botecos\Models\Prize;
use App\Domains\Botecos\Models\Visit;
use App\Domains\Botecos\Support\BtCatalog;
use App\Domains\Identity\Models\User;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Organização do concurso: edições, inscrições, jurados, visitas, classificação, resultado e prêmios. As fichas ficam em EvaluationService. */
class ContestService
{
    public function __construct(private readonly BtMedia $media, private readonly AuditLogger $audit) {}

    // ------------------------------------------------------------------ edições

    public function saveEdition(array $d, int $by, ?Edition $e = null): Edition
    {
        if ($e?->status === 'finished') {
            throw new TrackingException('edition_finished', 'O resultado já foi publicado. Reabra a edição para alterar.', 409);
        }
        $f = array_intersect_key($d, array_flip(['year', 'entries_from', 'entries_until', 'visits_from', 'visits_until', 'live_ranking', 'min_visits']));
        $f['name'] = BtCatalog::clean($d['name'], 120);
        $f['summary'] = BtCatalog::clean($d['summary'] ?? null, 400);
        $f['rules'] = BtCatalog::clean($d['rules'] ?? null, 40000);
        if (! $f['name']) {
            throw new TrackingException('invalid_name', 'Informe o nome da edição.', 422);
        }
        if ($f['entries_from'] > $f['entries_until'] || $f['visits_from'] > $f['visits_until'] || $f['visits_until'] < $f['entries_until']) {
            throw new TrackingException('invalid_dates', 'Confira as datas: cada período precisa começar antes de terminar, e as visitas terminam depois das inscrições.', 422);
        }
        try {
            $f['weights'] = Scoring::weights($d['weights'] ?? null);
        } catch (BtError $x) {
            throw new TrackingException($x->key, $x->getMessage(), 422);
        }
        $f['tiebreakers'] = Scoring::tiebreakers($d['tiebreakers'] ?? null);
        if ($e && Evaluation::where('edition_id', $e->id)->whereNull('voided_at')->exists()
            && ($f['weights'] != Scoring::weights($e->weights) || $f['tiebreakers'] !== Scoring::tiebreakers($e->tiebreakers) || (int) $f['min_visits'] !== (int) $e->min_visits)) {
            throw new TrackingException('rules_locked', 'Pesos, desempates e número mínimo de visitas não mudam depois da primeira avaliação.', 409);
        }
        $cities = array_values(array_unique(array_map('intval', $d['municipality_ids'] ?? [])));
        if ($e && $cities && ($out = Entry::where('edition_id', $e->id)->whereIn('status', ['pending', 'approved'])->whereHas('place', fn ($q) => $q->whereNotIn('municipality_id', $cities))->with('place.municipality')->first())) {
            throw new TrackingException('city_in_use', "Já há inscrição de {$out->place->municipality?->name}: a cidade não pode sair desta edição.", 409);
        }
        $names = collect($d['categories'] ?? [])->map(fn ($c) => ['id' => $c['id'] ?? null, 'name' => BtCatalog::clean($c['name'] ?? null, 80)])->filter(fn ($c) => $c['name'])->values();
        if ($names->isEmpty() || $names->pluck('name')->map(fn ($n) => mb_strtolower($n))->duplicates()->isNotEmpty()) {
            throw new TrackingException('invalid_categories', 'Informe pelo menos uma categoria do concurso, sem nomes repetidos.', 422);
        }

        return DB::transaction(function () use ($e, $f, $names, $cities, $by) {
            $new = ! $e;
            if ($new) {
                $base = BtCatalog::slug($f['name'], 'edicao');
                $base = str_contains($base, (string) $f['year']) ? $base : "{$base}-{$f['year']}";
                $slug = $base;
                for ($i = 2; Edition::where('slug', $slug)->exists(); $i++) {
                    $slug = "{$base}-{$i}";
                }
                $e = Edition::create($f + ['slug' => $slug, 'status' => 'draft']);
            } else {
                $e->update($f);
            }
            $e->municipalities()->sync($cities);
            $keep = $names->pluck('id')->filter()->all();
            foreach ($e->categories()->whereNotIn('id', $keep)->get() as $old) {
                if (Entry::where('edition_category_id', $old->id)->exists()) {
                    throw new TrackingException('category_in_use', "A categoria {$old->name} já tem inscrições e não pode ser apagada.", 409);
                }
                $old->delete();
            }
            foreach ($names as $i => $c) {
                $row = $c['id'] ? EditionCategory::where('edition_id', $e->id)->findOrFail($c['id']) : new EditionCategory(['edition_id' => $e->id]);
                $row->fill(['name' => $c['name'], 'position' => $i + 1])->save();
            }
            $this->audit->log($new ? 'botecos.edition_created' : 'botecos.edition_updated', $e, ['fields' => array_keys($f)], $by);
            PlaceService::forgetCache();

            return $e->refresh();
        });
    }

    public function publishEdition(Edition $e, bool $on, int $by): Edition
    {
        if ($e->status === 'finished') {
            throw new TrackingException('edition_finished', 'O resultado já foi publicado.', 409);
        }
        if ($on && ! $e->rules) {
            throw new TrackingException('rules_required', 'Escreva o regulamento antes de publicar a edição.', 422);
        }
        if (! $on && $e->entries()->exists()) {
            throw new TrackingException('has_entries', 'A edição já tem inscrições e não pode voltar a rascunho.', 409);
        }
        $e->update(['status' => $on ? 'published' : 'draft']);
        $this->audit->log($on ? 'botecos.edition_published' : 'botecos.edition_unpublished', $e, [], $by);
        PlaceService::forgetCache();

        return $e;
    }

    public function editionCover(Edition $e, UploadedFile $file): Edition
    {
        $path = $this->media->single($file, "botecos/edicoes/{$e->id}", 1600, 500);
        BtMedia::delete($e->cover_path);
        $e->update(['cover_path' => $path]);
        PlaceService::forgetCache();

        return $e;
    }

    // ------------------------------------------------------------------ inscrições

    /** Lojista inscreve (ou corrige, enquanto está em análise) o estabelecimento com um prato. */
    public function enter(Place $p, Edition $e, array $d, int $by): Entry
    {
        if ($p->status !== 'published') {
            throw new TrackingException('place_not_published', 'O estabelecimento precisa estar publicado no guia para participar.', 422);
        }
        if (! $e->acceptsEntries()) {
            throw new TrackingException('entries_closed', 'As inscrições desta edição não estão abertas.', 422);
        }
        if (! $e->cities()->contains('id', $p->municipality_id)) {
            throw new TrackingException('other_city', 'Esta edição é só para estabelecimentos de '.$e->cities()->pluck('name')->join(', ', ' e ').'.', 422);
        }
        if (! $e->categories()->where('id', $d['category_id'])->exists()) {
            throw new TrackingException('invalid_category', 'Escolha uma categoria desta edição.', 422);
        }
        $entry = Entry::where('edition_id', $e->id)->where('place_id', $p->id)->first();
        if ($entry && $entry->status === 'approved') {
            throw new TrackingException('entry_approved', 'A inscrição já foi aprovada. Para trocar o prato, fale com a organização.', 409);
        }
        $dish = BtCatalog::clean($d['dish_name'], 100);
        if (! $dish) {
            throw new TrackingException('invalid_name', 'Informe o nome do prato.', 422);
        }
        $f = ['edition_category_id' => $d['category_id'], 'dish_name' => $dish, 'dish_description' => BtCatalog::clean($d['dish_description'] ?? null, 600),
            'dish_price_cents' => $d['dish_price_cents'] ?? null, 'status' => 'pending', 'review_note' => null, 'rules_accepted_at' => now()];
        if ($entry) {
            $entry->update($f);
        } else {
            $entry = Entry::create($f + ['code' => $this->code(Entry::class, 'CB'), 'edition_id' => $e->id, 'place_id' => $p->id]);
        }
        $this->audit->log('botecos.entry_submitted', $entry, ['edition_id' => $e->id, 'place_id' => $p->id], $by);

        return $entry;
    }

    public function dishPhoto(Entry $entry, UploadedFile $file): Entry
    {
        if ($entry->status === 'approved' || $entry->edition->status === 'finished') {
            throw new TrackingException('entry_approved', 'A inscrição já foi aprovada. Para trocar a foto, fale com a organização.', 409);
        }
        $path = $this->media->single($file, "botecos/{$entry->place_id}/concurso", 1200, 400);
        BtMedia::delete($entry->dish_photo_path);
        $entry->update(['dish_photo_path' => $path]);

        return $entry;
    }

    public function withdraw(Entry $entry, int $by): Entry
    {
        if ($entry->edition->status === 'finished' || $entry->evaluations()->exists()) {
            throw new TrackingException('cannot_withdraw', 'O estabelecimento já foi avaliado. Para sair do concurso, fale com a organização.', 409);
        }
        DB::transaction(function () use ($entry, $by) {
            $entry->visits()->delete();
            $entry->update(['status' => 'withdrawn']);
            $this->audit->log('botecos.entry_withdrawn', $entry, [], $by);
        });

        return $entry;
    }

    public function decideEntry(Entry $entry, bool $approve, ?string $note, int $by): Entry
    {
        if ($entry->edition->status === 'finished') {
            throw new TrackingException('edition_finished', 'O resultado já foi publicado.', 409);
        }
        if ($entry->status === 'withdrawn' || ($approve && $entry->status === 'approved')) {
            throw new TrackingException('invalid_status', 'Essa decisão não vale para a situação atual da inscrição.', 409);
        }
        if (! $approve && ! $note) {
            throw new TrackingException('reason_required', 'Escreva o motivo: o lojista vê este texto.', 422);
        }
        $entry->update($approve ? ['status' => 'approved', 'approved_at' => now(), 'review_note' => null] : ['status' => 'rejected', 'review_note' => BtCatalog::clean($note, 400)]);
        $this->audit->log($approve ? 'botecos.entry_approved' : 'botecos.entry_rejected', $entry, ['note' => $note], $by);
        PlaceService::forgetCache();

        return $entry;
    }

    // ------------------------------------------------------------------ jurados e visitas

    public function inviteJuror(Edition $e, string $email, string $name, int $by): Juror
    {
        $this->open($e);
        $email = mb_strtolower(trim($email));
        $j = Juror::where('edition_id', $e->id)->where('invited_email', $email)->first();
        if ($j && $j->status !== 'removed') {
            throw new TrackingException('already_juror', 'Essa pessoa já é jurada desta edição (ou já foi convidada).', 409);
        }
        $name = BtCatalog::clean($name, 80) ?? $email;
        $j ? $j->update(['status' => 'invited', 'name' => $name, 'user_id' => null, 'accepted_at' => null])
            : $j = Juror::create(['edition_id' => $e->id, 'invited_email' => $email, 'name' => $name, 'status' => 'invited']);
        $this->audit->log('botecos.juror_invited', $e, ['juror_id' => $j->id], $by);

        return $j;
    }

    public function acceptInvite(User $u, int $jurorId): Juror
    {
        $j = Juror::with('edition')->where('status', 'invited')->find($jurorId);
        if (! $j || mb_strtolower((string) $u->email) !== $j->invited_email) {
            throw new TrackingException('not_found', 'Convite não encontrado para esta conta. Entre com o e-mail que recebeu o convite.', 404);
        }
        $j->update(['user_id' => $u->id, 'status' => 'active', 'accepted_at' => now()]);
        $this->audit->log('botecos.juror_accepted', $j->edition, ['juror_id' => $j->id], $u->id);

        return $j;
    }

    /** Tira o jurado: visitas ainda não feitas são liberadas; fichas enviadas continuam valendo (anular é decisão à parte). */
    public function removeJuror(Edition $e, int $jurorId, int $by): void
    {
        $this->open($e);
        $j = Juror::where('edition_id', $e->id)->findOrFail($jurorId);
        DB::transaction(function () use ($e, $j, $by) {
            $j->visits()->where('status', 'assigned')->whereDoesntHave('evaluations')->delete();
            $j->update(['status' => 'removed']);
            $this->audit->log('botecos.juror_removed', $e, ['juror_id' => $j->id], $by);
        });
    }

    /** Jurado não avalia estabelecimento da própria conta. */
    private function conflicts(Juror $j, Entry $entry): bool
    {
        $owner = $entry->place->owner;

        return $owner && ($owner->id === $j->user_id || mb_strtolower((string) $owner->email) === $j->invited_email);
    }

    /** Marca visitas escolhidas à mão. Devolve quantas foram criadas. */
    public function assign(Edition $e, array $entryIds, array $jurorIds, ?string $date, int $by, ?array $cities = null): int
    {
        $this->open($e);
        $this->checkDate($e, $date);
        $entries = Entry::with('place.owner')->where('edition_id', $e->id)->where('status', 'approved')->whereIn('id', $entryIds)->when($cities !== null, fn ($q) => $q->whereHas('place', fn ($p) => $p->whereIn('municipality_id', $cities)))->get();
        $jurors = Juror::where('edition_id', $e->id)->whereIn('status', ['active', 'invited'])->whereIn('id', $jurorIds)->get();
        $n = 0;
        foreach ($entries as $en) {
            foreach ($jurors as $j) {
                if ($this->conflicts($j, $en)) {
                    throw new TrackingException('conflict', "{$j->name} é responsável por {$en->place->name} e não pode avaliar esse estabelecimento.", 422);
                }
                $n += Visit::firstOrCreate(['entry_id' => $en->id, 'juror_id' => $j->id], ['edition_id' => $e->id, 'scheduled_for' => $date, 'status' => 'assigned'])->wasRecentlyCreated ? 1 : 0;
            }
        }
        $this->audit->log('botecos.visits_assigned', $e, ['created' => $n], $by);

        return $n;
    }

    /**
     * Distribui os jurados pelas inscrições aprovadas, equilibrando a quantidade de visitas. Todo participante recebe o
     * mesmo número de jurados, em qualquer cidade.
     *
     * @param  int[]|null  $cities  municípios do coordenador (null = a edição inteira)
     */
    public function distribute(Edition $e, int $perEntry, int $by, ?array $cities = null): int
    {
        $this->open($e);
        $entries = Entry::with('place.owner')->where('edition_id', $e->id)->where('status', 'approved')->when($cities !== null, fn ($q) => $q->whereHas('place', fn ($p) => $p->whereIn('municipality_id', $cities)))->orderBy('id')->get();
        $jurors = Juror::where('edition_id', $e->id)->whereIn('status', ['active', 'invited'])->orderBy('id')->get();
        if ($jurors->isEmpty() || $entries->isEmpty()) {
            throw new TrackingException('nothing_to_assign', 'É preciso ter jurados e inscrições aprovadas para distribuir as visitas.', 422);
        }
        $already = Visit::where('edition_id', $e->id)->get()->groupBy('entry_id')->map(fn ($g) => $g->pluck('juror_id')->all())->all();
        $blocked = $entries->mapWithKeys(fn ($en) => [$en->id => $jurors->filter(fn ($j) => $this->conflicts($j, $en))->pluck('id')->all()])->all();
        $plan = Scoring::assign($entries->pluck('id')->all(), $jurors->pluck('id')->all(), $perEntry, $already, $blocked);
        DB::transaction(function () use ($plan, $e, $by) {
            foreach ($plan as [$en, $j]) {
                Visit::create(['edition_id' => $e->id, 'entry_id' => $en, 'juror_id' => $j, 'status' => 'assigned']);
            }
            $this->audit->log('botecos.visits_distributed', $e, ['created' => count($plan)], $by);
        });

        return count($plan);
    }

    public function scheduleVisit(Visit $v, ?string $date, int $by): Visit
    {
        $this->open($v->edition);
        $this->checkDate($v->edition, $date);
        $v->update(['scheduled_for' => $date]);
        $this->audit->log('botecos.visit_scheduled', $v, ['date' => $date], $by);

        return $v;
    }

    public function removeVisit(Visit $v, int $by): void
    {
        $this->open($v->edition);
        if ($v->evaluations()->exists()) {
            throw new TrackingException('visit_done', 'Esta visita já tem ficha e fica no histórico.', 409);
        }
        $this->audit->log('botecos.visit_removed', $v, ['entry_id' => $v->entry_id, 'juror_id' => $v->juror_id], $by);
        $v->delete();
    }

    private function open(Edition $e): void
    {
        if ($e->status === 'finished') {
            throw new TrackingException('edition_finished', 'O resultado já foi publicado. Reabra a edição para alterar.', 409);
        }
    }

    private function checkDate(Edition $e, ?string $date): void
    {
        if ($date && ($date < $e->visits_from->format('Y-m-d') || $date > $e->visits_until->format('Y-m-d'))) {
            throw new TrackingException('invalid_date', 'A data precisa estar dentro do período de visitas da edição.', 422);
        }
    }

    // ------------------------------------------------------------------ classificação e resultado

    /**
     * Classificação calculada das fichas válidas. Quem tem menos visitas que o mínimo fica fora, em "waiting".
     *
     * @return array{rows: Collection<int, array>, waiting: Collection<int, Entry>}
     */
    public function ranking(Edition $e): array
    {
        $entries = Entry::with('place.municipality:id,name,uf', 'category')->where('edition_id', $e->id)->where('status', 'approved')->get()->keyBy('id');
        $sheets = Evaluation::where('edition_id', $e->id)->whereNull('voided_at')->whereIn('entry_id', $entries->keys())->get(['id', 'entry_id', 'scores'])->groupBy('entry_id');
        $rows = [];
        foreach ($entries as $en) {
            $s = $sheets[$en->id] ?? collect();
            if ($s->count() >= max(1, (int) $e->min_visits)) {
                $rows[] = ['id' => $en->id, 'visits' => $s->count(), 'entered' => $en->created_at->timestamp] + Scoring::average($s->pluck('scores')->all(), $e->weights);
            }
        }
        $ranked = collect(Scoring::rank($rows, $e->tiebreakers));
        // A mesma conta vale para todos; a posição na categoria e no município é a ordem dentro do grupo
        $within = function (callable $key) use ($ranked, $e): array {
            $out = [];
            foreach ($ranked->groupBy($key) as $group) {
                foreach (Scoring::rank($group->map(fn ($r) => array_intersect_key($r, array_flip(['id', 'visits', 'entered', 'total', 'criteria'])))->values()->all(), $e->tiebreakers) as $r) {
                    $out[$r['id']] = $r['position'];
                }
            }

            return $out;
        };
        $byCategory = $within(fn ($r) => $entries[$r['id']]->edition_category_id);
        $byCity = $within(fn ($r) => (int) $entries[$r['id']]->place->municipality_id);

        return ['rows' => $ranked->map(fn ($r) => $r + ['entry' => $entries[$r['id']], 'category_position' => $byCategory[$r['id']], 'city_position' => $byCity[$r['id']]]),
            'waiting' => $entries->reject(fn ($en) => $ranked->contains('id', $en->id))->values()];
    }

    /** Publica o resultado: congela posições e médias, entrega os prêmios por posição e liga os destaques. */
    public function publishResults(Edition $e, int $by): Edition
    {
        return DB::transaction(function () use ($e, $by) {
            $e = Edition::lockForUpdate()->findOrFail($e->id);
            if ($e->status !== 'published' || $e->phase() !== 'counting') {
                throw new TrackingException('not_counting', 'O resultado só pode ser publicado depois do fim do período de visitas.', 422);
            }
            if ($broken = app(EvaluationService::class)->verify($e)) {
                throw new TrackingException('integrity', 'A conferência de integridade encontrou problema na ficha '.implode(', ', $broken).'. O resultado não foi publicado.', 409);
            }
            ['rows' => $rows] = $this->ranking($e);
            if ($rows->isEmpty()) {
                throw new TrackingException('no_results', 'Nenhum participante tem o número mínimo de visitas.', 422);
            }
            foreach ($rows as $r) {
                $r['entry']->update(['final_position' => $r['position'], 'final_category_position' => $r['category_position'], 'final_city_position' => $r['city_position'], 'final_score' => $r['total']]);
            }
            foreach ($e->prizes()->whereNotNull('place_position')->get() as $prize) {
                foreach ($rows as $r) {
                    $pos = match (true) {
                        $prize->per_city => $r['city_position'],
                        (bool) $prize->edition_category_id => $r['entry']->edition_category_id === $prize->edition_category_id ? $r['category_position'] : null,
                        default => $r['position'],
                    };
                    if ($pos === $prize->place_position) {
                        $this->award($prize, $r['entry'], true);
                    }
                }
            }
            $e->update(['status' => 'finished', 'results_at' => now()]);
            $this->audit->log('botecos.results_published', $e, ['ranked' => $rows->count(), 'winner_entry_id' => $rows->first()['id']], $by);
            PlaceService::forgetCache();

            return $e;
        });
    }

    /** Corrige um resultado publicado por engano: só enquanto nenhum prêmio foi entregue. */
    public function reopen(Edition $e, string $reason, int $by): Edition
    {
        if ($e->status !== 'finished') {
            throw new TrackingException('invalid_status', 'Esta edição não está encerrada.', 409);
        }
        if (Award::where('edition_id', $e->id)->where('status', 'delivered')->exists()) {
            throw new TrackingException('prizes_delivered', 'Já há prêmio entregue: o resultado não pode ser reaberto.', 409);
        }

        return DB::transaction(function () use ($e, $reason, $by) {
            $places = Entry::whereIn('id', Award::where('edition_id', $e->id)->pluck('entry_id'))->pluck('place_id');
            Place::whereIn('id', $places)->where('featured_kind', 'prize')->update(['featured_until' => null, 'featured_kind' => null]);
            Award::where('edition_id', $e->id)->delete();
            Entry::where('edition_id', $e->id)->update(['final_position' => null, 'final_category_position' => null, 'final_city_position' => null, 'final_score' => null]);
            $e->update(['status' => 'published', 'results_at' => null]);
            $this->audit->log('botecos.results_reopened', $e, ['reason' => $reason], $by);
            PlaceService::forgetCache();

            return $e;
        });
    }

    // ------------------------------------------------------------------ prêmios

    public function savePrize(Edition $e, array $d, int $by, ?int $id = null): Prize
    {
        $this->open($e);
        if (! empty($d['edition_category_id']) && ! $e->categories()->where('id', $d['edition_category_id'])->exists()) {
            throw new TrackingException('invalid_category', 'Escolha uma categoria desta edição.', 422);
        }
        $perCity = (bool) ($d['per_city'] ?? false);
        if ($perCity && (empty($d['place_position']) || ! empty($d['edition_category_id']))) {
            throw new TrackingException('invalid_prize', 'O prêmio por município precisa de uma colocação e vale para todas as categorias.', 422);
        }
        $f = ['per_city' => $perCity, 'title' => BtCatalog::clean($d['title'], 120), 'kind' => $d['kind'], 'description' => BtCatalog::clean($d['description'] ?? null, 800), 'conditions' => BtCatalog::clean($d['conditions'] ?? null, 800),
            'edition_category_id' => $d['edition_category_id'] ?? null, 'sponsor_id' => $d['sponsor_id'] ?? null, 'place_position' => $d['place_position'] ?? null, 'featured_days' => $d['featured_days'] ?? null];
        if (! $f['title']) {
            throw new TrackingException('invalid_name', 'Informe o nome do prêmio.', 422);
        }
        $p = $id ? Prize::where('edition_id', $e->id)->findOrFail($id) : new Prize(['edition_id' => $e->id, 'position' => (int) $e->prizes()->max('position') + 1]);
        $p->fill($f)->save();
        $this->audit->log('botecos.prize_saved', $p, ['edition_id' => $e->id], $by);

        return $p;
    }

    public function deletePrize(Edition $e, int $id, int $by): void
    {
        $this->open($e);
        $p = Prize::where('edition_id', $e->id)->findOrFail($id);
        $this->audit->log('botecos.prize_deleted', $p, ['title' => $p->title], $by);
        $p->delete();
    }

    private function award(Prize $prize, Entry $entry, bool $auto): Award
    {
        $a = Award::firstOrCreate(['prize_id' => $prize->id, 'entry_id' => $entry->id], ['code' => $this->code(Award::class, 'PR'), 'edition_id' => $prize->edition_id, 'title' => $prize->title, 'automatic' => $auto, 'status' => 'pending']);
        if ($a->wasRecentlyCreated && $prize->featured_days) {
            $place = $entry->place;
            $until = now()->addDays($prize->featured_days);
            if (! $place->isFeatured() || ($place->featured_kind === 'prize' && $place->featured_until->lt($until))) {
                $place->update(['featured_until' => $until, 'featured_kind' => 'prize']);
            }
        }

        return $a;
    }

    /** Prêmio sem posição (reportagem, entrevista, prêmio de patrocinador): a organização escolhe quem recebe. */
    public function grant(Edition $e, int $prizeId, int $entryId, int $by): Award
    {
        if ($e->status !== 'finished') {
            throw new TrackingException('not_finished', 'Publique o resultado antes de conceder prêmios.', 409);
        }
        $prize = Prize::where('edition_id', $e->id)->whereNull('place_position')->findOrFail($prizeId);
        $entry = Entry::where('edition_id', $e->id)->where('status', 'approved')->findOrFail($entryId);
        $a = $this->award($prize, $entry, false);
        $this->audit->log('botecos.prize_granted', $a, ['entry_id' => $entry->id], $by);
        PlaceService::forgetCache();

        return $a;
    }

    public function deliver(Award $a, bool $on, ?string $note, int $by): Award
    {
        $a->update(['status' => $on ? 'delivered' : 'pending', 'delivered_at' => $on ? now() : null, 'delivery_note' => BtCatalog::clean($note, 400)]);
        $this->audit->log($on ? 'botecos.prize_delivered' : 'botecos.prize_undelivered', $a, ['note' => $note], $by);

        return $a;
    }

    private function code(string $model, string $prefix): string
    {
        do {
            $c = BtCatalog::code($prefix);
        } while ($model::where('code', $c)->exists());

        return $c;
    }
}
