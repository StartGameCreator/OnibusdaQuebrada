<?php

namespace App\Domains\Delivery\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Delivery\Models\Courier;
use App\Domains\Delivery\Models\CourierDoc;
use App\Domains\Delivery\Models\Delivery;
use App\Domains\Delivery\Models\Store;
use App\Domains\Delivery\Models\StoreCourier;
use App\Domains\Delivery\Support\DlCatalog;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Support\PrivateFiles;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** Cadastro, documentos, disponibilidade e posição do entregador (regra 3: posição só enquanto está online). */
class CourierService
{
    public function __construct(private readonly AuditLogger $audit, private readonly DlNotifier $notifier) {}

    /** @param array{name:string, phone:string, cpf:string, vehicle:string, vehicle_model?:?string, plate?:?string, pix_key?:?string, municipality_id:int, network:bool, adult:bool} $d */
    public function save(User $u, array $d): Courier
    {
        $c = Courier::firstOrNew(['user_id' => $u->id], ['status' => 'draft']);
        if ($c->status === 'blocked') {
            throw new TrackingException('courier_blocked', 'Seu cadastro está bloqueado. Fale com a equipe.', 403);
        }
        if (empty($d['adult'])) {
            throw new TrackingException('adults_only', 'Só quem tem 18 anos ou mais pode entregar.', 422);
        }
        $phone = DlCatalog::phone($d['phone']) ?? throw new TrackingException('invalid_phone', 'Informe um celular com DDD.', 422);
        $cpf = DlCatalog::document($d['cpf']);
        if (! $cpf || strlen((string) preg_replace('/\D/', '', $cpf)) !== 11) {
            throw new TrackingException('invalid_cpf', 'CPF inválido. Confira os números.', 422);
        }
        $hash = DlCatalog::hash('document', $cpf);
        if (Courier::where('cpf_hash', $hash)->where('id', '!=', $c->id ?? 0)->exists()) {
            throw new TrackingException('duplicate_courier', 'Já existe um entregador com este CPF. Fale com a equipe.', 409);
        }
        $plate = strtoupper((string) preg_replace('/[^a-zA-Z0-9]/', '', (string) ($d['plate'] ?? ''))) ?: null;
        $motor = in_array($d['vehicle'], ['moto', 'car'], true);
        if ($motor && ! preg_match('/^[A-Z]{3}\d[A-Z0-9]\d{2}$/', (string) $plate)) {
            throw new TrackingException('invalid_plate', 'Informe a placa do veículo.', 422);
        }
        $new = ['name' => DlCatalog::clean($d['name'], 80) ?? $u->name, 'phone' => $phone, 'cpf' => $cpf, 'cpf_hash' => $hash, 'pix_key' => DlCatalog::clean($d['pix_key'] ?? null, 120), 'municipality_id' => $d['municipality_id'], 'vehicle' => $d['vehicle'],
            'vehicle_model' => $motor ? DlCatalog::clean($d['vehicle_model'] ?? null, 60) : null, 'plate' => $motor ? $plate : null, 'network' => (bool) $d['network']];
        // Mudou quem é ou com o que entrega: a equipe confere de novo
        $sensitive = $c->exists && $c->status === 'approved' && ($c->cpf_hash !== $hash || $c->vehicle !== $new['vehicle'] || $c->plate !== $new['plate']);
        $c->fill($new);
        if ($sensitive) {
            $c->fill(['status' => 'draft', 'online' => false, 'lat' => null, 'lng' => null]);
            CourierDoc::where('courier_id', $c->id)->delete();
        }
        $c->save();
        $this->audit->log('delivery.courier_saved', $c, [], $u->id);

        return $c;
    }

    public function doc(Courier $c, string $kind, UploadedFile $file): void
    {
        if (! in_array($c->status, ['draft', 'rejected'], true)) {
            throw new TrackingException('invalid_status', 'Seus documentos já foram enviados.', 409);
        }
        $r = PrivateFiles::put($file, "delivery/entregadores/{$c->id}", bin2hex(random_bytes(12)).'.'.$file->extension());
        $old = CourierDoc::where('courier_id', $c->id)->where('kind', $kind)->first();
        $old?->path && PrivateFiles::delete(null, $old->path);
        CourierDoc::updateOrCreate(['courier_id' => $c->id, 'kind' => $kind], ['path' => $r['path'], 'mime' => $file->getMimeType(), 'status' => 'pending']);
    }

    /** @return string[] */
    public function missingDocs(Courier $c): array
    {
        $have = $c->docs()->where('status', '!=', 'rejected')->pluck('kind')->all();

        return array_values(array_map(fn ($k) => DlCatalog::DOCS[$k], array_diff(DlCatalog::docsFor($c->vehicle), $have)));
    }

    public function submit(Courier $c): void
    {
        if (! in_array($c->status, ['draft', 'rejected'], true)) {
            throw new TrackingException('invalid_status', 'Este cadastro já foi enviado.', 409);
        }
        if ($m = $this->missingDocs($c)) {
            throw new TrackingException('docs_missing', 'Falta enviar: '.implode(', ', $m).'.', 422);
        }
        $c->update(['status' => 'pending', 'review_note' => null]);
        $this->audit->log('delivery.courier_submitted', $c, [], $c->user_id);
    }

    /** Decisão da equipe. Os arquivos são apagados assim que a decisão sai. */
    public function decide(Courier $c, string $decision, ?string $note, int $by): void
    {
        $from = ['approve' => ['pending'], 'reject' => ['pending'], 'block' => ['draft', 'pending', 'approved', 'rejected'], 'unblock' => ['blocked']][$decision];
        if (! in_array($c->status, $from, true)) {
            throw new TrackingException('invalid_status', 'Essa decisão não vale para a situação atual do cadastro.', 409);
        }
        $note = DlCatalog::clean($note, 400);
        if (in_array($decision, ['reject', 'block'], true) && ! $note) {
            throw new TrackingException('reason_required', 'Escreva o motivo: o entregador vê este texto.', 422);
        }
        $c->update(match ($decision) {
            'approve' => ['status' => 'approved', 'approved_at' => now(), 'review_note' => null],
            'reject' => ['status' => 'rejected', 'review_note' => $note],
            'block' => ['status' => 'blocked', 'review_note' => $note, 'online' => false, 'lat' => null, 'lng' => null],
            // Quem já tinha sido aprovado volta aprovado; os outros mandam os documentos
            'unblock' => ['status' => $c->approved_at ? 'approved' : 'draft', 'review_note' => null],
        });
        if ($decision !== 'unblock') {
            $this->eraseDocs($c, $decision === 'approve' ? 'approved' : 'rejected');
        }
        $this->audit->log("delivery.courier_{$decision}", $c, ['note' => $note], $by);
        $this->notifier->send([$c->user_id], 'courier', 'courier', ['approve' => 'Cadastro aprovado', 'reject' => 'Cadastro precisa de ajuste', 'block' => 'Cadastro bloqueado', 'unblock' => 'Cadastro liberado'][$decision], $note ?? 'Abra a área do entregador.', '/entregador');
    }

    public function eraseDocs(Courier $c, string $status): void
    {
        foreach ($c->docs as $x) {
            $x->path && PrivateFiles::delete(null, $x->path);
            $x->update(['path' => null, 'status' => $status]);
        }
    }

    // ------------------------------------------------------------------ online

    /** Pode ficar online: aprovado pela plataforma ou vinculado a uma loja que responde por ele. */
    public function canWork(Courier $c): bool
    {
        return $c->status === 'approved' || ($c->status !== 'blocked' && StoreCourier::where('courier_id', $c->id)->where('status', 'active')->exists());
    }

    public function online(Courier $c, bool $on, ?float $lat, ?float $lng): Courier
    {
        if ($on) {
            if (! $this->canWork($c)) {
                throw new TrackingException('courier_not_approved', 'Você fica online depois da aprovação do cadastro ou de uma loja vincular você.', 403);
            }
            if ($lat === null || $lng === null) {
                throw new TrackingException('location_required', 'Para ficar online, permita a localização enquanto trabalha.', 422);
            }
            $c->update(['online' => true, 'lat' => round($lat, 6), 'lng' => round($lng, 6), 'seen_at' => now()]);

            return $c;
        }
        if (Delivery::where('courier_id', $c->id)->where('status', 'picked')->exists()) {
            throw new TrackingException('delivery_running', 'Termine a entrega antes de ficar offline.', 409);
        }
        $c->update(['online' => false, 'lat' => null, 'lng' => null]);

        return $c;
    }

    /** Só o último ponto: não existe histórico de trajeto. */
    public function position(Courier $c, float $lat, float $lng): void
    {
        if (! $c->online) {
            throw new TrackingException('offline', 'Fique online para compartilhar a posição.', 409);
        }
        $c->update(['lat' => round($lat, 6), 'lng' => round($lng, 6), 'seen_at' => now()]);
        foreach (Delivery::with('order')->where('courier_id', $c->id)->where('status', 'picked')->get() as $d) {
            $d->order->user_id && $this->notifier->live('dl.position', ['code' => $d->order->code] + (DlView::position($c) ?? []), [$d->order->user_id]);
        }
    }

    // ------------------------------------------------------------------ vínculo com a loja

    public function link(Store $s, string $code, int $payCents, int $by): void
    {
        $id = DlCatalog::readCourierCode($code);
        $c = $id ? Courier::where('status', '!=', 'blocked')->find($id) : null;
        if (! $c) {
            throw new TrackingException('courier_code', 'Código não encontrado. O entregador vê o código dele na área do entregador.', 422);
        }
        if (StoreCourier::where('store_id', $s->id)->count() >= (int) config('onibus.delivery.max_couriers') && ! StoreCourier::where('store_id', $s->id)->where('courier_id', $c->id)->exists()) {
            throw new TrackingException('too_many_couriers', 'Limite de entregadores da loja atingido.', 422);
        }
        $row = StoreCourier::firstOrNew(['store_id' => $s->id, 'courier_id' => $c->id], ['status' => 'invited']);
        $row->pay_cents = $payCents;
        $row->save();
        if ($row->wasRecentlyCreated) {
            $this->notifier->send([$c->user_id], 'courier', 'invite', 'Convite de loja', "{$s->name} quer você como entregador.", '/entregador');
        }
        $this->audit->log('delivery.courier_linked', $s, ['courier' => $c->id, 'pay_cents' => $payCents], $by);
    }

    public function answer(Courier $c, int $linkId, bool $accept): void
    {
        $row = StoreCourier::where('courier_id', $c->id)->findOrFail($linkId);
        $accept ? $row->update(['status' => 'active']) : $this->unlink($row);
    }

    public function unlink(StoreCourier $row): void
    {
        if (Delivery::where('store_id', $row->store_id)->where('courier_id', $row->courier_id)->where('mode', 'own')->whereIn('status', ['assigned', 'picked'])->exists()) {
            throw new TrackingException('delivery_running', 'Há uma entrega em andamento com este entregador.', 409);
        }
        $row->delete();
    }

    /** Resumo do entregador: entregas e ganho do período. Ganho = valor combinado; quem paga é a loja. */
    public function summary(Courier $c): array
    {
        $since = fn ($at) => DB::table('dl_deliveries')->where('courier_id', $c->id)->where('status', 'done')->where('done_at', '>=', $at)->selectRaw('COUNT(*) AS n, COALESCE(SUM(pay_cents), 0) AS cents')->first();
        $now = now('America/Sao_Paulo');
        $out = [];
        foreach (['today' => $now->copy()->startOfDay(), 'week' => $now->copy()->startOfWeek(), 'month' => $now->copy()->startOfMonth()] as $k => $at) {
            $r = $since($at->utc());
            $out[$k] = ['count' => (int) $r->n, 'cents' => (int) $r->cents];
        }

        return $out;
    }
}
