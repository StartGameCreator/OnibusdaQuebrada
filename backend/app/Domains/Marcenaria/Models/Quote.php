<?php

namespace App\Domains\Marcenaria\Models;

use App\Domains\Marcenaria\Support\McCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Orçamento versionado com o retrato dos preços usados (price_snapshot) — mudar o catálogo depois não altera o que foi enviado. */
class Quote extends Model
{
    protected $table = 'mc_quotes';

    public const STATUS = ['draft' => 'Rascunho', 'sent' => 'Enviado', 'accepted' => 'Aceito', 'rejected' => 'Recusado', 'expired' => 'Vencido', 'superseded' => 'Substituído', 'changes_requested' => 'Alteração pedida'];

    protected $fillable = ['workshop_id', 'project_id', 'project_version_id', 'number', 'version', 'commercial_mode', 'status', 'valid_until', 'subtotal_cents', 'discount_cents',
        'tax_cents', 'fees_cents', 'commission_cents', 'total_cents', 'price_snapshot', 'notes', 'created_by_user_id', 'sent_at', 'accepted_at', 'customer_id', 'delivery_days', 'warranty_text', 'payment_terms', 'conditions', 'payment_methods', 'payment_schedule', 'content_hash', 'decided_at'];

    protected function casts(): array
    {
        return ['valid_until' => 'date', 'price_snapshot' => 'array', 'sent_at' => 'datetime', 'accepted_at' => 'datetime', 'payment_methods' => 'array', 'payment_schedule' => 'array', 'decided_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuoteItem::class, 'quote_id')->orderBy('position');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function workshop(): BelongsTo
    {
        return $this->belongsTo(Workshop::class, 'workshop_id');
    }

    public function isExpired(): bool
    {
        return $this->status === 'sent' && $this->valid_until && $this->valid_until->endOfDay()->isPast();
    }

    /** $internal: a marcenaria vê comissão e custos; o cliente vê só o preço. */
    public function toApiArray(bool $internal): array
    {
        $this->loadMissing('items');
        $status = $this->isExpired() ? 'expired' : $this->status;
        $hideKinds = $internal ? [] : ['overhead', 'margin'];

        return ['id' => $this->id, 'number' => $this->number, 'version' => $this->version, 'status' => $status, 'status_label' => self::STATUS[$status] ?? $status,
            'commercial_mode' => $this->commercial_mode, 'commercial_mode_label' => McCatalog::COMMERCIAL_MODES[$this->commercial_mode] ?? $this->commercial_mode,
            'valid_until' => $this->valid_until?->toDateString(), 'project_id' => $this->project_id, 'project_version_id' => $this->project_version_id,
            'subtotal_cents' => $internal ? $this->subtotal_cents : null, 'discount_cents' => $this->discount_cents, 'tax_cents' => $this->tax_cents, 'total_cents' => $this->total_cents,
            'commission_cents' => $internal ? $this->commission_cents : null, 'workshop_receives_cents' => $internal ? $this->total_cents - $this->commission_cents : null,
            'notes' => $this->notes, 'sent_at' => $this->sent_at?->toIso8601String(), 'accepted_at' => $this->accepted_at?->toIso8601String(),
            'items' => $this->items->filter(fn ($i) => ! in_array($i->kind, $hideKinds, true))->map(fn ($i) => ['kind' => $i->kind, 'description' => $i->description, 'quantity' => (float) $i->quantity,
                'unit' => $i->unit, 'unit_price_cents' => $i->unit_price_cents, 'total_cents' => $i->total_cents])->values(),
            // para o cliente, custos indiretos e margem entram diluídos num único item "serviços e administração"
            'hidden_cents' => $internal ? null : (int) $this->items->whereIn('kind', ['overhead', 'margin'])->sum('total_cents'),
            'snapshot' => $internal ? $this->price_snapshot : null];
    }
}
