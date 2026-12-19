<?php

namespace App\Domains\Barbearia\Services;

use App\Domains\Barbearia\Engine\QueueEta;
use App\Domains\Barbearia\Models\Appointment;
use App\Domains\Barbearia\Models\Member;
use App\Domains\Barbearia\Models\QueueEntry;
use App\Domains\Barbearia\Models\Service;
use App\Domains\Barbearia\Models\Shop;
use App\Domains\Barbearia\Support\BbCatalog;
use App\Domains\Identity\Models\User;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Fila de quem chegou (por ordem de chegada). O cliente entra pelo site (com conta) ou a recepção coloca o nome;
 * o acompanhamento é por um link com token, sem login. A espera mostrada é estimativa (QueueEta).
 */
class QueueService
{
    public function __construct(private readonly BbNotifier $notifier, private readonly ShopAccess $access) {}

    private function today(): string
    {
        return Carbon::now((string) config('onibus.barbearia.timezone', 'America/Sao_Paulo'))->format('Y-m-d');
    }

    public function setOpen(Shop $shop, bool $open): Shop
    {
        if ($open && ! $shop->queue_enabled) {
            throw new TrackingException('queue_disabled', 'Ative a fila nas configurações da vitrine primeiro.', 422);
        }
        $shop->update(['queue_open' => $open]);
        $this->notifier->live('bb.queue', ['shop_id' => $shop->id], $this->access->notifyIds($shop->id, 'queue.manage'));

        return $shop;
    }

    /** Entrada na fila: pelo cliente (site) ou pela barbearia (nome digitado). */
    public function join(Shop $shop, ?User $u, array $d, bool $byStaff = false): QueueEntry
    {
        if (! $shop->queue_enabled || ! $shop->queue_open) {
            throw new TrackingException('queue_closed', 'A fila desta barbearia está fechada agora.', 422);
        }
        $day = $this->today();
        if ($u && ! $byStaff && QueueEntry::where('shop_id', $shop->id)->where('day', $day)->where('customer_user_id', $u->id)
            ->whereIn('status', ['waiting', 'called', 'in_service'])->exists()) {
            throw new TrackingException('already_in_queue', 'Você já está na fila desta barbearia.', 409);
        }
        if (QueueEntry::where('shop_id', $shop->id)->where('day', $day)->where('status', 'waiting')->count() >= (int) config('onibus.barbearia.max_queue', 40)) {
            throw new TrackingException('queue_full', 'A fila está cheia agora. Tente daqui a pouco.', 422);
        }
        $service = ! empty($d['service_id']) ? Service::where('shop_id', $shop->id)->where('active', true)->find($d['service_id']) : null;
        $pref = ! empty($d['member_id']) ? Member::where('shop_id', $shop->id)->where('status', 'active')->find($d['member_id']) : null;
        $name = BbCatalog::clean($d['name'] ?? ($u?->name ? explode(' ', $u->name)[0] : null), 60) ?? 'Cliente';

        return DB::transaction(function () use ($shop, $u, $day, $service, $pref, $name, $byStaff) {
            Shop::whereKey($shop->id)->lockForUpdate()->first();   // numeração sem repetir
            $n = (int) QueueEntry::where('shop_id', $shop->id)->where('day', $day)->max('number') + 1;
            $e = QueueEntry::create(['shop_id' => $shop->id, 'day' => $day, 'number' => $n, 'token' => Str::random(24),
                'customer_user_id' => $byStaff ? null : $u?->id, 'customer_name' => $name, 'service_id' => $service?->id,
                'preferred_member_id' => $pref?->id, 'status' => 'waiting']);
            DB::afterCommit(fn () => $this->notifier->live('bb.queue', ['shop_id' => $shop->id], $this->access->notifyIds($shop->id, 'queue.manage')));

            return $e;
        });
    }

    /** Situação da fila com estimativa por posição. */
    public function board(Shop $shop): array
    {
        $day = $this->today();
        $entries = QueueEntry::with('service:id,name,duration_min')->where('shop_id', $shop->id)->where('day', $day)
            ->whereIn('status', ['waiting', 'called', 'in_service'])->orderBy('number')->get();
        $now = now();
        $members = Member::where('shop_id', $shop->id)->where('status', 'active')->get(['id', 'display_name', 'takes_bookings']);
        $freeIn = [];
        foreach ($members as $m) {
            $busyUntil = $now->copy();
            $current = $entries->firstWhere(fn ($e) => $e->member_id === $m->id && $e->status === 'in_service');
            if ($current) {
                $busyUntil = $current->started_at->copy()->addMinutes($current->service?->duration_min ?? 30);
            }
            // atendimento agendado em andamento ou começando nos próximos minutos também ocupa
            $ap = Appointment::where('member_id', $m->id)->whereIn('status', ['confirmed', 'in_service'])->where('starts_at', '<=', $now->copy()->addMinutes(20))
                ->where('ends_at', '>', $now)->orderByDesc('ends_at')->first();
            if ($ap && $ap->ends_at->gt($busyUntil)) {
                $busyUntil = $ap->ends_at;
            }
            if ($current || $ap || $entries->contains(fn ($e) => $e->member_id === $m->id)) {
                $freeIn[$m->id] = max(0, (int) ceil(($busyUntil->timestamp - $now->timestamp) / 60));
            }
        }
        if (! $freeIn) {   // ninguém atendendo ainda: considera quem está na equipe atendendo hoje
            foreach ($members as $m) {
                $freeIn[$m->id] = 0;
            }
        }
        $waiting = $entries->where('status', 'waiting')->values();
        $eta = QueueEta::estimate($freeIn, $waiting->map(fn ($e) => ['duration' => $e->service?->duration_min ?? 30, 'member_id' => $e->preferred_member_id])->all());

        return ['open' => (bool) $shop->queue_open, 'entries' => $entries, 'eta' => $waiting->pluck('id')->combine($eta)->all(), 'members' => $members];
    }

    public function publicStatus(string $token): array
    {
        $e = QueueEntry::where('token', $token)->firstOrFail();
        $shop = Shop::findOrFail($e->shop_id);
        $b = $this->board($shop);
        $ahead = $b['entries']->where('status', 'waiting')->where('number', '<', $e->number)->count();

        return ['shop' => ['name' => $shop->name, 'slug' => $shop->slug], 'number' => $e->number, 'status' => $e->status, 'ahead' => $e->status === 'waiting' ? $ahead : 0,
            'eta_min' => $e->status === 'waiting' ? ($b['eta'][$e->id] ?? null) : null,
            'member' => $e->member_id ? $b['members']->firstWhere('id', $e->member_id)?->display_name : null];
    }

    public function leave(string $token): void
    {
        $e = QueueEntry::where('token', $token)->whereIn('status', ['waiting', 'called'])->firstOrFail();
        $e->update(['status' => 'left', 'finished_at' => now()]);
        $this->notifier->live('bb.queue', ['shop_id' => $e->shop_id], $this->access->notifyIds($e->shop_id, 'queue.manage'));
    }

    /** Ações da barbearia: chamar, começar, concluir, desistiu. */
    public function act(Member $actor, Shop $shop, int $entryId, string $action, ?int $memberId = null): QueueEntry
    {
        $e = QueueEntry::where('shop_id', $shop->id)->findOrFail($entryId);
        $member = $memberId ? Member::where('shop_id', $shop->id)->where('status', 'active')->findOrFail($memberId) : $actor;
        $map = ['call' => [['waiting'], 'called'], 'start' => [['waiting', 'called'], 'in_service'], 'finish' => [['in_service'], 'done'], 'left' => [['waiting', 'called'], 'left']];
        if (! isset($map[$action]) || ! in_array($e->status, $map[$action][0], true)) {
            throw new TrackingException('invalid_move', 'Ação não permitida para esta pessoa da fila agora.', 409);
        }
        $f = ['status' => $map[$action][1]];
        if ($action === 'call') {
            $f += ['called_at' => now(), 'member_id' => $member->id];
        } elseif ($action === 'start') {
            $f += ['started_at' => now(), 'member_id' => $e->member_id ?? $member->id];
        } else {
            $f += ['finished_at' => now()];
        }
        $e->update($f);
        $this->notifier->live('bb.queue', ['shop_id' => $shop->id], $this->access->notifyIds($shop->id, 'queue.manage'));
        if ($action === 'call' && $e->customer_user_id) {
            $this->notifier->notice($e->customer_user_id, 'queue', 'Sua vez chegou!', "{$shop->name}: {$member->display_name} está te chamando (senha {$e->number}).", null, $shop->id);
        }

        return $e;
    }
}
