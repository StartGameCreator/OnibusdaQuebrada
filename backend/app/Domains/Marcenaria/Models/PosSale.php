<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Venda de balcão (PDV). Documento sem valor fiscal enquanto o módulo fiscal estiver desligado. */
class PosSale extends Model
{
    protected $table = 'mc_pos_sales';

    protected $fillable = ['workshop_id', 'code', 'client_uuid', 'branch_id', 'register_id', 'session_id', 'customer_id', 'price_table_id', 'seller_user_id', 'operator_user_id', 'status',
        'gross_cents', 'subtotal_cents', 'discount_cents', 'surcharge_cents', 'total_cents', 'paid_cents', 'change_cents', 'receivable_cents', 'cost_cents', 'notes', 'draft',
        'offline', 'offline_created_at', 'sync_warnings', 'completed_at', 'cancelled_at', 'cancelled_by', 'cancel_reason'];

    protected function casts(): array
    {
        return ['draft' => 'array', 'sync_warnings' => 'array', 'offline' => 'boolean', 'offline_created_at' => 'datetime', 'completed_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function items()
    {
        return $this->hasMany(PosSaleItem::class, 'sale_id')->orderBy('position');
    }

    public function payments()
    {
        return $this->hasMany(PosPayment::class, 'sale_id');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }
}
