<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Item recebido: quantidade aceita, recusada na conferência e devolvida depois. */
class PurchaseReceiptItem extends Model
{
    protected $table = 'mc_purchase_receipt_items';

    protected $fillable = ['receipt_id', 'po_item_id', 'item_type', 'item_id', 'description', 'quantity', 'rejected_quantity', 'returned_quantity', 'unit_cost_cents', 'lot', 'note'];

    protected function casts(): array
    {
        return ['quantity' => 'float', 'rejected_quantity' => 'float', 'returned_quantity' => 'float'];
    }

    public $timestamps = false;
}
