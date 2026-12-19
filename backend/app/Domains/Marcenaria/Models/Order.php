<?php

namespace App\Domains\Marcenaria\Models;

use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Engine\OrderFlow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Pedido (um vendedor por pedido), ADR-066. Pago só por webhook confirmado na API do Mercado Pago ou baixa manual permitida. */
class Order extends Model
{
    protected $table = 'mc_orders';

    protected $fillable = ['code', 'workshop_id', 'customer_user_id', 'project_id', 'quote_id', 'kind', 'status', 'subtotal_cents', 'total_cents', 'commission_cents', 'currency',
        'delivery_address', 'paid_at', 'completed_at', 'cancelled_at', 'digital_product_id', 'commission_bp', 'downloaded_at', 'channel', 'branch_id', 'seller_user_id'];

    protected $hidden = ['delivery_address'];

    protected function casts(): array
    {
        return ['delivery_address' => 'encrypted', 'paid_at' => 'datetime', 'completed_at' => 'datetime', 'cancelled_at' => 'datetime', 'downloaded_at' => 'datetime'];
    }

    public function workshop(): BelongsTo
    {
        return $this->belongsTo(Workshop::class, 'workshop_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_user_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class, 'quote_id');
    }

    public function digitalProduct(): BelongsTo
    {
        return $this->belongsTo(DigitalProduct::class, 'digital_product_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'order_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'order_id')->orderByDesc('id');
    }

    public function toApiArray(bool $internal): array
    {
        $this->loadMissing(['items', 'workshop', 'customer', 'project']);

        return ['id' => $this->id, 'code' => $this->code, 'kind' => $this->kind, 'status' => $this->status, 'status_label' => OrderFlow::LABELS[$this->status] ?? $this->status,
            'subtotal_cents' => $this->subtotal_cents, 'total_cents' => $this->total_cents, 'commission_cents' => $internal ? $this->commission_cents : null,
            'currency' => $this->currency, 'paid_at' => $this->paid_at?->toIso8601String(), 'completed_at' => $this->completed_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(), 'created_at' => $this->created_at?->toIso8601String(), 'quote_id' => $this->quote_id,
            'next' => $internal ? OrderFlow::manualNext($this->status, $this->kind) : [],
            'workshop' => $this->workshop ? ['id' => $this->workshop->id, 'slug' => $this->workshop->slug, 'trade_name' => $this->workshop->trade_name] : null,
            'customer' => $this->customer ? ['id' => $this->customer->id, 'name' => $this->customer->name] : null,
            'project' => $this->project ? ['id' => $this->project->id, 'code' => $this->project->code, 'title' => $this->project->title] : null,
            'digital_product' => $this->digital_product_id ? (fn ($d) => $d ? ['id' => $d->id, 'slug' => $d->slug, 'title' => $d->title] : null)($this->digitalProduct) : null,
            'downloaded_at' => $this->downloaded_at?->toIso8601String(),
            'items' => $this->items->map(fn ($i) => ['kind' => $i->kind, 'description' => $i->description, 'quantity' => (float) $i->quantity, 'unit_price_cents' => $i->unit_price_cents, 'total_cents' => $i->total_cents])];
    }
}
