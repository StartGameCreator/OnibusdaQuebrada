<?php

namespace App\Domains\Marcenaria\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Marcenaria\Engine\DigitalSale;
use App\Domains\Marcenaria\Engine\EngineError;
use App\Domains\Marcenaria\Models\CuttingPlan;
use App\Domains\Marcenaria\Models\DigitalProduct;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\OrderItem;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Domains\Identity\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Projetos digitais (ADR-068, seção 19). O pacote é um retrato do projeto validado (3D, plano de corte final,
 * lista de materiais sem preços, manual) sem nenhum dado do cliente; arquivos extras ficam no disco privado.
 * Acesso só do comprador com pagamento confirmado, por link assinado que vence em minutos.
 * O primeiro acesso ao conteúdo conclui o pedido (antes disso a marcenaria ainda pode estornar).
 */
class DigitalService
{
    public const FILE_EXT = ['pdf', 'dxf', 'dwg', 'zip', 'skp', 'stl', 'obj', 'step', 'stp', 'png', 'jpg', 'jpeg'];

    public const LINK_MINUTES = 10;

    public function __construct(private readonly AuditLogger $audit, private readonly ProductionService $prod, private readonly PlatformSettings $settings,
        private readonly CommerceService $commerce, private readonly McNotifier $notify, private readonly WorkshopAccess $access) {}

    // ------------------------------------------------------------------ marcenaria

    /** Pacote do projeto validado. Exige validação técnica e plano de corte final da versão atual. */
    public function package(Project $p): array
    {
        if ($p->is_preliminary || ! $p->technical_validated_at || ! $p->current_version_id) {
            throw new TrackingException('not_validated', 'Só projeto validado tecnicamente pode virar projeto digital.', 422);
        }
        $plan = CuttingPlan::where('project_version_id', $p->current_version_id)->where('status', 'final')->first()
            ?? throw new TrackingException('plan_not_final', 'Finalize o plano de corte da versão validada antes.', 422);
        $result = $p->currentVersion->snapshot['result'] ?? null;
        $bom = $this->prod->bom($p);
        $lines = array_map(fn ($l) => array_diff_key($l, array_flip(['total_cents', 'unit_price_cents', 'material_id'])), $bom['lines'] ?? []);
        $planView = $this->prod->planView($plan);
        unset($planView['id'], $planView['finalized_at']);

        return [
            'version' => ['number' => $p->currentVersion->number, 'hash' => $p->currentVersion->geometry_hash, 'frozen_at' => now()->toIso8601String()],
            'summary' => ['modules' => count($result['modules'] ?? []), 'pieces' => $result['totals']['pieces'] ?? null, 'sheets' => $plan->sheets_count,
                'overall' => $result['overall'] ?? null],
            'result' => $result,
            'plan' => $planView,
            'bom' => ['lines' => array_values($lines), 'note' => 'Quantidades do plano de corte final. Preços variam por região: consulte seus fornecedores.'],
            'assembly' => $this->prod->assembly($p),
        ];
    }

    public function save(Workshop $w, User $by, array $d, ?DigitalProduct $dp = null): DigitalProduct
    {
        $data = array_intersect_key($d, array_flip(['title', 'description', 'price_cents', 'license', 'license_terms', 'customizable']));
        if (array_key_exists('customizable', $data)) {
            $data['customizable'] = (bool) $data['customizable'];
        }
        if (! $dp) {
            if (empty($d['rights_confirmed'])) {
                throw new TrackingException('rights_required', 'Confirme que você pode vender este projeto e que ele não tem dados do cliente.', 422);
            }
            $p = Project::where('workshop_id', $w->id)->findOrFail($d['project_id']);
            $dp = DigitalProduct::create($data + ['workshop_id' => $w->id, 'project_id' => $p->id, 'slug' => Str::slug(mb_substr($data['title'], 0, 60)).'-'.Str::lower(Str::random(5)),
                'status' => 'draft', 'package' => $this->package($p), 'files' => []]);
            $this->audit->log('marcenaria.digital_created', $dp, ['project' => $p->id], $by->id);

            return $dp;
        }
        $dp->update($data);
        if (! empty($d['refresh_package']) && $dp->project_id) {
            $dp->update(['package' => $this->package(Project::where('workshop_id', $w->id)->findOrFail($dp->project_id))]);
        }

        return $dp->refresh();
    }

    public function addFile(DigitalProduct $dp, UploadedFile $file, User $by): array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        if (! in_array($ext, self::FILE_EXT, true)) {
            throw new TrackingException('file_type', 'Tipo de arquivo não aceito: '.implode(', ', self::FILE_EXT).'.', 422);
        }
        $files = $dp->files ?? [];
        if (count(array_filter($files, fn ($f) => empty($f['removed_at']))) >= 20) {
            throw new TrackingException('too_many_files', 'Limite de 20 arquivos por projeto.', 422);
        }
        $id = (string) Str::uuid();
        $sha = hash_file('sha256', $file->getRealPath());
        ['disk' => $disk, 'path' => $path] = \App\Domains\Marcenaria\Support\PrivateFiles::put($file, "marcenaria/digital/{$dp->id}", "{$id}.{$ext}");
        $files[] = ['id' => $id, 'disk' => $disk, 'path' => $path, 'name' => mb_substr(preg_replace('/[^\w.\- ]+/u', '_', (string) $file->getClientOriginalName()), 0, 120),
            'bytes' => (int) $file->getSize(), 'sha256' => $sha, 'added_at' => now()->toIso8601String()];
        $dp->update(['files' => $files]);
        $this->audit->log('marcenaria.digital_file_added', $dp, ['file' => $id], $by->id);

        return $this->filesView($dp);
    }

    public function removeFile(DigitalProduct $dp, string $fileId, User $by): array
    {
        $files = $dp->files ?? [];
        $idx = collect($files)->search(fn ($f) => $f['id'] === $fileId && empty($f['removed_at']));
        if ($idx === false) {
            throw new TrackingException('not_found', 'Arquivo não encontrado.', 404);
        }
        if (Order::where('digital_product_id', $dp->id)->whereIn('status', ['paid', 'completed'])->exists()) {
            // já vendido: some para novos compradores, mas quem comprou antes continua baixando o que comprou
            $files[$idx]['removed_at'] = now()->toIso8601String();
        } else {
            \App\Domains\Marcenaria\Support\PrivateFiles::delete($files[$idx]['disk'] ?? 'local', $files[$idx]['path']);
            array_splice($files, $idx, 1);
        }
        $dp->update(['files' => array_values($files)]);
        $this->audit->log('marcenaria.digital_file_removed', $dp, ['file' => $fileId], $by->id);

        return $this->filesView($dp);
    }

    /** Arquivos vigentes; para um comprador, também os retirados depois da compra dele. */
    public function filesView(DigitalProduct $dp, ?Order $o = null): array
    {
        $paidAt = $o?->paid_at?->toIso8601String();
        $visible = array_filter($dp->files ?? [], fn ($f) => empty($f['removed_at']) || ($paidAt && $f['removed_at'] > $paidAt));

        return array_values(array_map(fn ($f) => ['id' => $f['id'], 'name' => $f['name'], 'bytes' => $f['bytes'], 'added_at' => $f['added_at'] ?? null], $visible));
    }

    public function setCover(DigitalProduct $dp, UploadedFile $img): DigitalProduct
    {
        if ($dp->cover_path) {
            Storage::disk('public')->delete($dp->cover_path);
        }
        $dp->update(['cover_path' => $img->store("marcenaria/digital-covers/{$dp->workshop_id}", 'public')]);

        return $dp;
    }

    public function publish(DigitalProduct $dp, bool $on, User $by): DigitalProduct
    {
        if ($dp->status === 'suspended') {
            throw new TrackingException('suspended', 'Projeto suspenso pela equipe. Fale com o suporte.', 422);
        }
        if ($on) {
            if ((int) $dp->price_cents <= 0 || ! $dp->license) {
                throw new TrackingException('incomplete', 'Defina preço e licença antes de publicar.', 422);
            }
            if (! $dp->package && ! $dp->files) {
                throw new TrackingException('empty', 'O projeto precisa ter conteúdo.', 422);
            }
            if ($dp->workshop?->status !== 'active') {
                throw new TrackingException('workshop_inactive', 'Sua vitrine precisa estar publicada.', 422);
            }
        }
        if ($on && $dp->status !== 'published') {
            // segundo nível (ADR-070): publicar na loja é medido; só cobra se a regra for ligada
            app(ChargeService::class)->run('digital_publish', $dp->workshop, $by, null, fn () => $dp->update(['status' => 'published']));
        } else {
            $dp->update(['status' => $on ? 'published' : 'draft']);
        }
        $this->audit->log('marcenaria.digital_'.($on ? 'published' : 'unpublished'), $dp, [], $by->id);

        return $dp;
    }

    // ------------------------------------------------------------------ comprador

    public function buy(DigitalProduct $dp, User $u): Order
    {
        if ($dp->status !== 'published') {
            throw new TrackingException('not_available', 'Este projeto não está à venda.', 422);
        }
        if (WorkshopMember::where('workshop_id', $dp->workshop_id)->where('user_id', $u->id)->where('status', 'active')->exists()) {
            throw new TrackingException('own_product', 'Você faz parte desta marcenaria.', 422);
        }
        if (Order::where('digital_product_id', $dp->id)->where('customer_user_id', $u->id)->whereIn('status', ['paid', 'completed'])->exists()) {
            throw new TrackingException('already_bought', 'Você já comprou este projeto. Veja em Minhas compras.', 422);
        }
        $pending = Order::where('digital_product_id', $dp->id)->where('customer_user_id', $u->id)->where('status', 'awaiting_payment')->first();
        if ($pending) {
            return $pending;
        }
        try {
            $price = DigitalSale::price((int) $dp->price_cents, $this->settings->int('digital_product_commission_bp'), $this->settings->int('commission_min_cents'));
        } catch (EngineError $e) {
            throw new TrackingException($e->key, $e->getMessage(), 422);
        }
        $o = DB::transaction(function () use ($dp, $u, $price) {
            $o = Order::create(['code' => 'DIG-'.strtoupper(Str::random(8)), 'workshop_id' => $dp->workshop_id, 'customer_user_id' => $u->id, 'digital_product_id' => $dp->id, 'kind' => 'digital',
                'status' => 'awaiting_payment', 'subtotal_cents' => $price['total_cents'], 'total_cents' => $price['total_cents'], 'commission_cents' => $price['commission_cents'],
                'commission_bp' => $price['commission_bp'], 'currency' => 'BRL']);
            OrderItem::create(['order_id' => $o->id, 'kind' => 'digital', 'description' => "Projeto digital: {$dp->title} (licença {$dp->license})", 'quantity' => 1,
                'unit_price_cents' => $price['total_cents'], 'total_cents' => $price['total_cents']]);
            $this->audit->log('marcenaria.digital_ordered', $o, ['product' => $dp->id], $u->id);

            return $o;
        });
        $this->notify->send('mc.order', ['order_id' => $o->id, 'workshop_id' => $o->workshop_id, 'status' => $o->status], $this->access->notifyIds((int) $o->workshop_id, 'quotes.manage'));

        return $o;
    }

    /** Pedido digital do comprador, só com pagamento confirmado. */
    public function owned(User $u, int $orderId): Order
    {
        $o = Order::where('customer_user_id', $u->id)->where('kind', 'digital')->with('digitalProduct.workshop')->findOrFail($orderId);
        if (! in_array($o->status, ['paid', 'completed'], true) || ! $o->digitalProduct) {
            throw new TrackingException('not_paid', 'O conteúdo é liberado quando o pagamento é confirmado.', 403);
        }

        return $o;
    }

    /** Primeiro acesso ao conteúdo conclui o pedido. */
    private function delivered(Order $o, User $u): void
    {
        if (! $o->downloaded_at) {
            $o->update(['downloaded_at' => now()]);
            if ($o->status === 'paid') {
                $this->commerce->moveOrder($o, 'completed', $u);
            }
        }
    }

    public function content(User $u, int $orderId): array
    {
        $o = $this->owned($u, $orderId);
        $this->delivered($o, $u);
        $dp = $o->digitalProduct;
        $this->audit->log('marcenaria.digital_opened', $o, [], $u->id);

        return ['order' => ['id' => $o->id, 'code' => $o->code], 'product' => $dp->toPublicArray(), 'package' => $dp->package, 'files' => $this->filesView($dp, $o),
            'license' => ['kind' => $dp->license, 'terms' => $dp->license_terms, 'licensee' => $u->name, 'order' => $o->code]];
    }

    /** Link assinado, válido por poucos minutos, amarrado ao pedido, ao arquivo e ao comprador. */
    public function link(User $u, int $orderId, string $fileId): array
    {
        $o = $this->owned($u, $orderId);
        $f = collect($this->filesView($o->digitalProduct, $o))->firstWhere('id', $fileId) ?? throw new TrackingException('not_found', 'Arquivo não encontrado.', 404);
        $this->delivered($o, $u);
        $exp = now()->addMinutes(self::LINK_MINUTES);

        return ['url' => URL::temporarySignedRoute('api.v1.marceneiro.digital.download', $exp, ['order' => $o->id, 'file' => $f['id'], 'u' => $u->id]), 'expires_at' => $exp->toIso8601String(), 'name' => $f['name']];
    }

    /** Resolve o download do link assinado (a assinatura já foi conferida pelo middleware). */
    public function resolveDownload(int $orderId, string $fileId, int $userId): array
    {
        $o = Order::where('customer_user_id', $userId)->where('kind', 'digital')->whereIn('status', ['paid', 'completed'])->with('digitalProduct')->findOrFail($orderId);
        $allowed = collect($this->filesView($o->digitalProduct, $o))->pluck('id')->all();
        $f = in_array($fileId, $allowed, true) ? collect($o->digitalProduct->files)->firstWhere('id', $fileId) : null;
        $f ?? abort(404);
        if (! \App\Domains\Marcenaria\Support\PrivateFiles::exists($f['disk'] ?? 'local', $f['path'])) {
            abort(404);
        }
        $this->audit->log('marcenaria.digital_downloaded', $o, ['file' => $fileId], $userId);

        return ['disk' => $f['disk'] ?? 'local', 'path' => $f['path'], 'name' => $f['name']];
    }
}
