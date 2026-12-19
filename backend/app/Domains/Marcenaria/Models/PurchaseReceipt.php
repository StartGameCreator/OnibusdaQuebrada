<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Recebimento de mercadoria (com ou sem pedido; com ou sem NF-e), com conferência e avaliação do fornecedor. */
class PurchaseReceipt extends Model
{
    protected $table = 'mc_purchase_receipts';

    protected $fillable = ['workshop_id', 'code', 'purchase_order_id', 'vendor_id', 'warehouse_id', 'nfe_key', 'nfe_number', 'total_cents', 'rating_delivery', 'rating_quality', 'notes', 'received_by', 'received_at'];

    protected function casts(): array
    {
        return ['received_at' => 'datetime'];
    }

    public function items()
    {
        return $this->hasMany(PurchaseReceiptItem::class, 'receipt_id');
    }
}
