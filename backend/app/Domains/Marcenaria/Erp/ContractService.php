<?php

namespace App\Domains\Marcenaria\Erp;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Marcenaria\Engine\ContractText;
use App\Domains\Marcenaria\Engine\Proposal;
use App\Domains\Marcenaria\Models\Contract;
use App\Domains\Marcenaria\Models\ContractTemplate;
use App\Domains\Marcenaria\Models\Customer;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\Quote;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Support\ContractTemplates;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Str;

/**
 * Contratos (ADR-079, seção 15): modelos editáveis por tipo (rascunhos iniciais marcados para revisão jurídica; editar o
 * texto cria nova versão e volta a "revisão pendente"), contrato gerado do pedido/proposta com texto congelado e hash,
 * link de aceite eletrônico simples (registra nome, documento mascarado, IP, navegador e data). Provedor de assinatura
 * eletrônica fica preparado (`signature_provider`, `provider_envelope_id`) e só é usado quando configurado.
 */
class ContractService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function templates(int $ws): array
    {
        if (! ContractTemplate::where('workshop_id', $ws)->exists()) {
            foreach (ContractTemplates::KINDS as $kind => $name) {
                ContractTemplate::create(['workshop_id' => $ws, 'kind' => $kind, 'name' => $name, 'body' => ContractTemplates::body($kind)]);
            }
        }

        return ContractTemplate::where('workshop_id', $ws)->orderBy('kind')->orderBy('id')->get()->map(fn ($t) => ['id' => $t->id, 'kind' => $t->kind, 'kind_label' => ContractTemplates::KINDS[$t->kind] ?? $t->kind,
            'name' => $t->name, 'body' => $t->body, 'version' => $t->version, 'legal_review' => $t->legal_review, 'reviewed_by' => $t->reviewed_by, 'reviewed_at' => $t->reviewed_at?->toIso8601String(),
            'active' => $t->active, 'fields' => ContractText::fields($t->body)])->all();
    }

    public function saveTemplate(WorkshopMember $m, ?int $id, array $d): ContractTemplate
    {
        $this->templates($m->workshop_id);
        $t = $id ? ContractTemplate::where('workshop_id', $m->workshop_id)->findOrFail($id) : new ContractTemplate(['workshop_id' => $m->workshop_id, 'version' => 0]);
        $bodyChanged = isset($d['body']) && $d['body'] !== $t->body;
        $t->fill(array_intersect_key($d, array_flip(['kind', 'name', 'body', 'active'])));
        if ($bodyChanged || ! $t->exists) {
            $t->version = (int) $t->version + 1;
            $t->legal_review = 'pending';
            $t->reviewed_by = null;
            $t->reviewed_at = null;
        }
        $t->save();
        $this->audit->log('marcenaria.contract_template_saved', $t, ['version' => $t->version], $m->user_id);

        return $t;
    }

    /** A marcenaria registra quem revisou juridicamente esta versão do texto. */
    public function markReviewed(WorkshopMember $m, int $id, string $by): ContractTemplate
    {
        $t = ContractTemplate::where('workshop_id', $m->workshop_id)->findOrFail($id);
        $t->update(['legal_review' => 'reviewed', 'reviewed_by' => mb_substr($by, 0, 120), 'reviewed_at' => now()]);
        $this->audit->log('marcenaria.contract_template_reviewed', $t, ['by' => $by, 'version' => $t->version], $m->user_id);

        return $t;
    }

    private function money(int $c): string
    {
        return 'R$ '.number_format($c / 100, 2, ',', '.');
    }

    /** Dados do pedido/proposta para os campos {{…}}. */
    public function vars(Workshop $w, ?Quote $q, ?Order $o, ?Customer $c): array
    {
        $q ??= $o?->quote_id ? Quote::find($o->quote_id) : null;
        $items = $q ? $q->items()->whereNotIn('kind', ['overhead', 'margin'])->orderBy('position')->get()->map(fn ($i) => $i->description.' — '.rtrim(rtrim(number_format((float) $i->quantity, 3, ',', ''), '0'), ',').' '.$i->unit)->all() : [];
        $specs = $q ? collect($q->price_snapshot['bom'] ?? [])->pluck('name')->filter()->unique()->values()->all() : [];
        $sched = [];
        if ($q?->payment_schedule) {
            foreach (Proposal::schedule((int) ($o?->total_cents ?? $q->total_cents), $q->payment_schedule) as $s) {
                $sched[] = "{$s['label']}: ".$this->money($s['amount_cents']).' ('.Proposal::TRIGGERS[$s['trigger']].($s['due_on'] ? ' '.implode('/', array_reverse(explode('-', $s['due_on']))) : '').($s['due_days'] ? ", em até {$s['due_days']} dias" : '').')';
            }
        }

        return ['empresa' => $w->legal_name ?: $w->trade_name, 'empresa_documento' => $w->document ? ($w->document_type === 'cnpj' ? 'CNPJ ' : 'CPF ').$w->document : null, 'empresa_endereco' => $w->address,
            'cliente' => $c?->name ?? $o?->customer?->name, 'cliente_documento' => $c?->document ? ($c->person_type === 'pj' ? 'CNPJ ' : 'CPF ').$c->document : null, 'cliente_endereco' => $c?->address ?? $o?->delivery_address,
            'numero_orcamento' => $q?->number, 'versao_orcamento' => $q ? (string) $q->version : null, 'projeto' => $q?->project?->title ?? $o?->project?->title, 'itens' => $items ?: null,
            'especificacoes' => $specs ? 'Materiais e ferragens: '.implode(', ', $specs).'.' : null, 'valor_total' => ($o ?? $q) ? $this->money((int) ($o?->total_cents ?? $q->total_cents)) : null,
            'condicoes_pagamento' => $q?->payment_terms ?: $w->payment_terms, 'cronograma_pagamento' => $sched ?: null,
            'prazo_entrega' => $q?->delivery_days ? "Até {$q->delivery_days} dias corridos após a aprovação e o pagamento do sinal, salvo o previsto no cronograma." : null,
            'garantia' => $q?->warranty_text ?: $w->warranty_policy, 'condicoes_comerciais' => $q?->conditions, 'data' => now()->locale('pt_BR')->translatedFormat('d \d\e F \d\e Y')];
    }

    public function generate(WorkshopMember $m, array $d): array
    {
        $t = ContractTemplate::where('workshop_id', $m->workshop_id)->where('active', true)->findOrFail($d['template_id']);
        $o = ! empty($d['order_id']) ? Order::where('workshop_id', $m->workshop_id)->findOrFail($d['order_id']) : null;
        $q = ! empty($d['quote_id']) ? Quote::where('workshop_id', $m->workshop_id)->findOrFail($d['quote_id']) : ($o?->quote_id ? Quote::find($o->quote_id) : null);
        $o ??= $q ? Order::where('quote_id', $q->id)->first() : null;
        $cid = $d['customer_id'] ?? $q?->customer_id;
        $c = $cid ? Customer::where('workshop_id', $m->workshop_id)->find($cid) : null;
        $r = ContractText::render($t->body, $this->vars(Workshop::findOrFail($m->workshop_id), $q, $o, $c));
        $k = Contract::create(['workshop_id' => $m->workshop_id, 'template_id' => $t->id, 'template_version' => $t->version, 'quote_id' => $q?->id, 'order_id' => $o?->id, 'customer_id' => $c?->id,
            'kind' => $t->kind, 'title' => mb_substr($d['title'] ?? ($t->name.($q ? " — {$q->number} v{$q->version}" : '')), 0, 160), 'body' => $r['text'], 'content_hash' => hash('sha256', $r['text']),
            'status' => 'draft', 'created_by' => $m->user_id]);
        $this->audit->log('marcenaria.contract_generated', $k, ['template' => $t->id, 'version' => $t->version, 'missing' => $r['missing']], $m->user_id);

        return ['id' => $k->id, 'code' => $k->refresh()->code, 'missing' => $r['missing'], 'template_reviewed' => $t->legal_review === 'reviewed'];
    }

    private function contract(int $ws, int $id): Contract
    {
        return Contract::where('workshop_id', $ws)->findOrFail($id);
    }

    public function updateBody(WorkshopMember $m, int $id, string $body): Contract
    {
        $k = $this->contract($m->workshop_id, $id);
        if ($k->status !== 'draft') {
            throw new TrackingException('contract_frozen', 'Contrato enviado não muda: cancele e gere outro.', 409);
        }
        $k->update(['body' => $body, 'content_hash' => hash('sha256', $body)]);
        $this->audit->log('marcenaria.contract_edited', $k, [], $m->user_id);

        return $k;
    }

    public function send(WorkshopMember $m, int $id, int $days): array
    {
        $k = $this->contract($m->workshop_id, $id);
        if (! in_array($k->status, ['draft', 'sent'], true)) {
            throw new TrackingException('contract_closed', 'Contrato assinado ou cancelado.', 409);
        }
        if (preg_match('/\[\[[a-z0-9_.]+ — preencher\]\]/', $k->body)) {
            throw new TrackingException('contract_incomplete', 'Preencha os campos marcados [[… — preencher]] antes de enviar.', 422);
        }
        $token = Str::random(48);
        $k->update(['status' => 'sent', 'sent_at' => $k->sent_at ?? now(), 'token_hash' => hash('sha256', $token), 'link_expires_at' => now()->addDays($days), 'signature_provider' => 'simple_link']);
        $this->audit->log('marcenaria.contract_sent', $k, [], $m->user_id);

        return ['url' => rtrim((string) config('onibus.marceneiro_frontend_url'), '/').'/contrato/'.$token, 'expires_at' => $k->link_expires_at->toIso8601String()];
    }

    private function byToken(string $token): Contract
    {
        $k = Contract::where('token_hash', hash('sha256', $token))->first();
        if (! $k || $k->status === 'cancelled' || ($k->status === 'sent' && $k->link_expires_at?->isPast())) {
            throw new TrackingException('link_invalid', 'Link inválido ou vencido. Peça um novo à marcenaria.', 404);
        }

        return $k;
    }

    public function publicView(string $token): array
    {
        $k = $this->byToken($token);
        $w = Workshop::find($k->workshop_id);

        return ['code' => $k->code, 'title' => $k->title, 'body' => $k->body, 'content_hash' => $k->content_hash, 'status' => $k->status, 'company' => $w?->trade_name,
            'signed' => $k->status === 'signed' ? ['name' => $k->signer_name, 'document' => $k->signer_document_masked, 'at' => $k->signed_at?->toIso8601String()] : null];
    }

    public function sign(string $token, array $d): array
    {
        return $this->doSign($this->byToken($token), $d, null);
    }

    /** Aceite pelo portal do cliente (logado, dono do pedido): mesmo registro do link, com o usuário. */
    public function signByAccount(Contract $k, int $userId, array $d): array
    {
        if ($k->status === 'cancelled') {
            throw new TrackingException('contract_not_open', 'Contrato cancelado.', 409);
        }

        return $this->doSign($k, $d + ['via' => 'account'], $userId);
    }

    private function doSign(Contract $k, array $d, ?int $userId): array
    {
        if ($k->status !== 'sent') {
            throw new TrackingException('contract_not_open', 'Este contrato já foi assinado ou não está disponível.', 409);
        }
        if (! hash_equals($k->content_hash, hash('sha256', $k->body))) {
            throw new TrackingException('content_changed', 'O texto não confere com o enviado. Peça um novo contrato.', 409);
        }
        $k->update(['status' => 'signed', 'signed_at' => now(), 'signer_name' => mb_substr($d['name'], 0, 120), 'signer_document_masked' => Proposal::maskDocument($d['document']),
            'signer_ip' => $d['ip'] ?? null, 'signer_user_agent' => isset($d['user_agent']) ? mb_substr($d['user_agent'], 0, 200) : null]);
        $this->audit->log('marcenaria.contract_signed', $k, ['hash' => $k->content_hash, 'via' => $d['via'] ?? 'link'], $userId);

        return ['status' => 'signed', 'signed_at' => $k->signed_at->toIso8601String(), 'content_hash' => $k->content_hash];
    }

    public function cancel(WorkshopMember $m, int $id, string $reason): Contract
    {
        $k = $this->contract($m->workshop_id, $id);
        if ($k->status === 'cancelled') {
            return $k;
        }
        $k->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancel_reason' => mb_substr($reason, 0, 300), 'token_hash' => null]);
        $this->audit->log('marcenaria.contract_cancelled', $k, ['reason' => $reason], $m->user_id);

        return $k;
    }

    public function list(WorkshopMember $m): array
    {
        return Contract::where('workshop_id', $m->workshop_id)->orderByDesc('id')->limit(300)->get()->map(fn ($k) => ['id' => $k->id, 'code' => $k->code, 'title' => $k->title, 'kind' => $k->kind,
            'kind_label' => ContractTemplates::KINDS[$k->kind] ?? $k->kind, 'status' => $k->status, 'quote_id' => $k->quote_id, 'order_id' => $k->order_id, 'template_version' => $k->template_version,
            'content_hash' => $k->content_hash, 'body' => $k->body, 'signer_name' => $k->signer_name, 'signer_document' => $k->signer_document_masked, 'signer_ip' => $k->signer_ip,
            'sent_at' => $k->sent_at?->toIso8601String(), 'signed_at' => $k->signed_at?->toIso8601String(), 'cancel_reason' => $k->cancel_reason, 'provider' => $k->signature_provider,
            'incomplete' => (bool) preg_match('/\[\[[a-z0-9_.]+ — preencher\]\]/', $k->body)])->all();
    }

    /** Provedor de assinatura eletrônica: preparado, desligado enquanto não houver contrato e credencial. */
    public function esignStatus(): array
    {
        $p = config('onibus.marcenaria.esign_provider');

        return ['provider' => $p ?: null, 'configured' => false, 'note' => $p ? 'Provedor informado, mas a integração ainda não foi homologada.' : 'Sem provedor de assinatura eletrônica: usamos o aceite eletrônico simples pelo link (nome, documento, IP, data e código do texto).'];
    }
}
