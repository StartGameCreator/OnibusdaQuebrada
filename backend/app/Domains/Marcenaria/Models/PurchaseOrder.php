<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Pedido de compra (rascunho → aprovação → enviado → recebimento parcial/integral). */
class PurchaseOrder extends Model
{
    protected $table = 'mc_purchase_orders';

    protected $fillable = ['workshop_id', 'code', 'vendor_id', 'warehouse_id', 'status', 'total_cents', 'expected_on', 'installments', 'first_due_days', 'notes', 'origin', 'created_by', 'approved_by', 'approved_at', 'sent_at', 'cancelled_at'];

    protected function casts(): array
    {
        return ['expected_on' => 'date', 'origin' => 'array', 'approved_at' => 'datetime', 'sent_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function items()
    {
        return $this->hasMany(PurchaseOrderItem::class, 'purchase_order_id');
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }
}
