<?php

namespace App\Domains\Marcenaria\Erp;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Marcenaria\Engine\FiscalCheck;
use App\Domains\Marcenaria\Models\FiscalDocument;
use App\Domains\Marcenaria\Models\FiscalRule;
use App\Domains\Marcenaria\Models\FiscalSetting;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\OrderItem;
use App\Domains\Marcenaria\Models\PosSale;
use App\Domains\Marcenaria\Models\PosSaleItem;
use App\Domains\Marcenaria\Models\Product;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

/**
 * Fiscal (ADR-079, seção 27) — PREPARADO E DESLIGADO. Guarda a configuração da empresa (regime, ambiente, séries, CSC e
 * certificado A1 criptografados), as regras fiscais versionadas e aprovadas pelo contador (CFOP, CST/CSOSN, alíquotas
 * informadas — nada fixo no código) e monta pré-notas conferidas (`Engine/FiscalCheck`). Não assina, não transmite e não
 * gera DANFE: isso depende da biblioteca oficial (NFePHP), da homologação com a SEFAZ/prefeitura e da liberação por
 * `MARCENARIA_FISCAL_ENABLED`. Enquanto isso, todo comprovante continua "sem valor fiscal".
 */
class FiscalService
{
    public const OPERATIONS = ['goods_sale' => 'Venda de mercadoria', 'custom_manufacture' => 'Fabricação sob encomenda', 'service' => 'Prestação de serviço', 'return' => 'Devolução'];

    public const MODELS = ['55' => 'NF-e (modelo 55)', '65' => 'NFC-e (modelo 65)', 'nfse' => 'NFS-e'];

    public function __construct(private readonly AuditLogger $audit) {}

    private function setting(int $ws): FiscalSetting
    {
        return FiscalSetting::firstOrCreate(['workshop_id' => $ws], ['environment' => 'homologacao']);
    }

    /** Situação do módulo: por que ainda não emite. */
    public function availability(): array
    {
        $lib = class_exists('NFePHP\\NFe\\Tools');

        return ['enabled' => (bool) config('onibus.marcenaria.fiscal_enabled') && $lib, 'flag' => (bool) config('onibus.marcenaria.fiscal_enabled'), 'library' => $lib,
            'reason' => ! $lib ? 'A biblioteca fiscal (NFePHP) não está instalada neste servidor.' : (! config('onibus.marcenaria.fiscal_enabled') ? 'Módulo fiscal desligado (MARCENARIA_FISCAL_ENABLED=false) até a homologação.' : null)];
    }

    public function settings(WorkshopMember $m): array
    {
        $s = $this->setting($m->workshop_id);

        return ['regime' => $s->regime, 'environment' => $s->environment, 'state_registration' => $s->state_registration, 'municipal_registration' => $s->municipal_registration,
            'nfse_standard' => $s->nfse_standard, 'nfe_series' => $s->nfe_series, 'nfe_next_number' => $s->nfe_next_number, 'nfce_series' => $s->nfce_series, 'nfce_next_number' => $s->nfce_next_number,
            'csc_configured' => (bool) $s->nfce_csc, 'certificate' => $s->certificate_path ? ['subject' => $s->certificate_subject, 'document' => $s->certificate_document,
                'valid_until' => $s->certificate_valid_until?->toIso8601String(), 'expired' => $s->certificate_valid_until?->isPast()] : null,
            'accountant_name' => $s->accountant_name, 'enabled' => $s->enabled, 'availability' => $this->availability(), 'operations' => self::OPERATIONS, 'models' => self::MODELS];
    }

    public function saveSettings(WorkshopMember $m, array $d): void
    {
        $s = $this->setting($m->workshop_id);
        if (! empty($d['enabled']) && ! $this->availability()['enabled']) {
            throw new TrackingException('fiscal_unavailable', $this->availability()['reason'], 422);
        }
        if (($d['environment'] ?? null) === 'producao' && ! $this->availability()['enabled']) {
            throw new TrackingException('fiscal_unavailable', 'Ambiente de produção só depois de homologar e ligar o módulo fiscal.', 422);
        }
        $s->update(array_intersect_key($d, array_flip(['regime', 'environment', 'state_registration', 'municipal_registration', 'nfse_standard', 'nfe_series', 'nfe_next_number',
            'nfce_series', 'nfce_next_number', 'nfce_csc_id', 'nfce_csc', 'accountant_name', 'accountant_contact', 'enabled'])));
        $this->audit->log('marcenaria.fiscal_settings', $s, array_keys(array_diff_key($d, ['nfce_csc' => 1, 'nfce_csc_id' => 1])), $m->user_id);
    }

    /** Certificado A1 (.pfx): conferido com a senha, guardado criptografado em disco privado; nunca sai pela API. */
    public function uploadCertificate(WorkshopMember $m, UploadedFile $file, string $password): array
    {
        $raw = (string) file_get_contents($file->getRealPath());
        $certs = [];
        if (! function_exists('openssl_pkcs12_read') || ! @openssl_pkcs12_read($raw, $certs, $password)) {
            throw new TrackingException('bad_certificate', 'Não foi possível abrir o certificado: confira o arquivo .pfx e a senha.', 422);
        }
        $info = openssl_x509_parse($certs['cert']) ?: [];
        $cn = (string) ($info['subject']['CN'] ?? '');
        preg_match('/(\d{14}|\d{11})\s*$/', $cn, $doc);
        $until = isset($info['validTo_time_t']) ? now()->setTimestamp((int) $info['validTo_time_t']) : null;
        if ($until && $until->isPast()) {
            throw new TrackingException('certificate_expired', 'Este certificado já venceu.', 422);
        }
        $s = $this->setting($m->workshop_id);
        $path = "marcenaria-fiscal/{$m->workshop_id}/certificado.pfx.enc";
        Storage::disk('local')->put($path, Crypt::encryptString(base64_encode($raw)));
        $s->update(['certificate_path' => $path, 'certificate_password' => $password, 'certificate_subject' => mb_substr($cn, 0, 200),
            'certificate_document' => $doc[1] ?? null, 'certificate_valid_until' => $until]);
        $this->audit->log('marcenaria.fiscal_certificate', $s, ['subject' => $cn, 'valid_until' => $until?->toIso8601String()], $m->user_id);

        return ['subject' => $cn, 'document' => $doc[1] ?? null, 'valid_until' => $until?->toIso8601String()];
    }

    public function rules(int $ws): array
    {
        return FiscalRule::where('workshop_id', $ws)->orderByDesc('active')->orderBy('operation')->orderByDesc('version')->get()->map(fn ($r) => ['id' => $r->id, 'name' => $r->name,
            'operation' => $r->operation, 'operation_label' => self::OPERATIONS[$r->operation] ?? $r->operation, 'document_model' => $r->document_model, 'cfop' => $r->cfop, 'icms_cst' => $r->icms_cst,
            'icms_csosn' => $r->icms_csosn, 'taxes' => $r->taxes, 'service_code' => $r->service_code, 'version' => $r->version, 'valid_from' => $r->valid_from->toDateString(),
            'valid_until' => $r->valid_until?->toDateString(), 'approved_by' => $r->approved_by, 'active' => $r->active])->all();
    }

    /** Regra nova ou nova versão (a anterior fica inativa e guardada; documentos antigos apontam para a versão usada). */
    public function saveRule(WorkshopMember $m, ?int $id, array $d): FiscalRule
    {
        $taxes = array_filter($d['taxes'] ?? [], fn ($v, $k) => preg_match('/^[a-z_]{2,20}_bp$/', $k) && is_numeric($v) && $v >= 0 && $v <= 10000, ARRAY_FILTER_USE_BOTH);
        $base = ['workshop_id' => $m->workshop_id, 'name' => $d['name'], 'operation' => $d['operation'], 'document_model' => $d['document_model'], 'cfop' => $d['cfop'] ?? null,
            'icms_cst' => $d['icms_cst'] ?? null, 'icms_csosn' => $d['icms_csosn'] ?? null, 'taxes' => array_map('intval', $taxes), 'service_code' => $d['service_code'] ?? null,
            'valid_from' => $d['valid_from'], 'valid_until' => $d['valid_until'] ?? null, 'approved_by' => $d['approved_by'], 'active' => true];
        if ($id) {
            $old = FiscalRule::where('workshop_id', $m->workshop_id)->findOrFail($id);
            $old->update(['active' => false]);
            $r = FiscalRule::create($base + ['version' => $old->version + 1]);
        } else {
            $r = FiscalRule::create($base + ['version' => 1]);
        }
        $this->audit->log('marcenaria.fiscal_rule_saved', $r, ['version' => $r->version, 'approved_by' => $r->approved_by], $m->user_id);

        return $r;
    }

    /** Monta e confere a pré-nota de uma venda do balcão ou de um pedido. Não emite. */
    public function prepare(WorkshopMember $m, array $d): array
    {
        $s = $this->setting($m->workshop_id);
        $today = today()->toDateString();
        if (! empty($d['pos_sale_id'])) {
            $sale = PosSale::where('workshop_id', $m->workshop_id)->where('status', 'completed')->findOrFail($d['pos_sale_id']);
            $products = Product::whereIn('id', PosSaleItem::where('sale_id', $sale->id)->pluck('product_id')->filter())->get()->keyBy('id');
            $items = PosSaleItem::where('sale_id', $sale->id)->get()->map(fn ($i) => ['description' => $i->description, 'ncm' => $products[$i->product_id]->fiscal['ncm'] ?? null,
                'gtin' => $products[$i->product_id]->barcode ?? null, 'quantity' => (float) $i->quantity - (float) ($i->returned_quantity ?? 0), 'unit' => $i->unit, 'cents' => (int) $i->total_cents])->all();
            $total = (int) $sale->total_cents;
            $operation = $d['operation'] ?? 'goods_sale';
        } else {
            $o = Order::where('workshop_id', $m->workshop_id)->findOrFail($d['order_id']);
            $items = OrderItem::where('order_id', $o->id)->get()->map(fn ($i) => ['description' => $i->description, 'ncm' => null, 'gtin' => null, 'quantity' => (float) $i->quantity, 'unit' => 'un', 'cents' => (int) $i->total_cents])->all();
            $total = (int) $o->total_cents;
            $operation = $d['operation'] ?? ($o->kind === 'custom' ? 'custom_manufacture' : 'goods_sale');
        }
        $model = $d['model'];
        $rule = FiscalRule::where('workshop_id', $m->workshop_id)->where('active', true)->where('operation', $operation)->where('document_model', $model)
            ->where('valid_from', '<=', $today)->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>=', $today))->orderByDesc('version')->first();
        $cfg = ['regime' => $s->regime, 'environment' => $s->environment, 'certificate_valid_until' => $s->certificate_valid_until?->toDateString(),
            'series' => $model === '65' ? $s->nfce_series : $s->nfe_series, 'next_number' => $model === '65' ? $s->nfce_next_number : $s->nfe_next_number];
        $ruleArr = $rule ? ['document_model' => $rule->document_model, 'cfop' => $rule->cfop, 'icms_cst' => $rule->icms_cst, 'icms_csosn' => $rule->icms_csosn, 'taxes' => $rule->taxes ?? [],
            'service_code' => $rule->service_code, 'valid_from' => $rule->valid_from->toDateString(), 'valid_until' => $rule->valid_until?->toDateString()] : null;
        $issues = FiscalCheck::issues($model, $cfg, $ruleArr, $items, $today);
        $doc = FiscalDocument::create(['workshop_id' => $m->workshop_id, 'model' => $model, 'status' => $issues ? 'invalid' : 'ready', 'environment' => $s->environment, 'rule_id' => $rule?->id,
            'rule_version' => $rule?->version, 'pos_sale_id' => $sale->id ?? null, 'order_id' => $o->id ?? null, 'total_cents' => $total,
            'payload' => ['operation' => $operation, 'items' => $items, 'taxes_preview' => $rule ? FiscalCheck::amounts($total, $rule->taxes ?? []) : [], 'cfop' => $rule?->cfop], 'issues' => $issues, 'created_by' => $m->user_id]);
        $this->audit->log('marcenaria.fiscal_prepared', $doc, ['issues' => count($issues)], $m->user_id);

        return ['id' => $doc->id, 'status' => $doc->status, 'issues' => $issues, 'payload' => $doc->payload, 'availability' => $this->availability()];
    }

    public function documents(int $ws): array
    {
        return FiscalDocument::where('workshop_id', $ws)->orderByDesc('id')->limit(200)->get()->map(fn ($d) => ['id' => $d->id, 'model' => $d->model, 'status' => $d->status,
            'environment' => $d->environment, 'total_cents' => (int) $d->total_cents, 'pos_sale_id' => $d->pos_sale_id, 'order_id' => $d->order_id, 'issues' => $d->issues ?? [],
            'payload' => $d->payload, 'rule_version' => $d->rule_version, 'created_at' => $d->created_at?->toIso8601String()])->all();
    }

    /** Emissão: bloqueada até o módulo ser homologado e ligado. Nunca finge autorização. */
    public function emit(WorkshopMember $m, int $id): never
    {
        FiscalDocument::where('workshop_id', $m->workshop_id)->findOrFail($id);
        $a = $this->availability();
        throw new TrackingException('fiscal_disabled', ($a['reason'] ?? 'Emissão fiscal ainda não homologada.').' Nenhum documento foi enviado; o comprovante continua sem valor fiscal.', 503);
    }
}
