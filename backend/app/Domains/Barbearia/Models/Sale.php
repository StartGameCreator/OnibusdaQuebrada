<?php

namespace App\Domains\Barbearia\Models;

use App\Domains\Barbearia\Support\Codes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sale extends Model
{
    protected $table = 'bb_sales';

    protected $fillable = ['code', 'shop_id', 'appointment_id', 'queue_entry_id', 'customer_user_id', 'customer_name', 'created_by', 'method', 'subtotal_cents', 'discount_cents', 'total_cents', 'prepaid_cents', 'coupon_id', 'cancelled_at', 'cancelled_by', 'cancel_reason'];

    protected function casts(): array
    {
        return ['customer_name' => 'encrypted', 'cancelled_at' => 'datetime'];
    }

    public const METHODS = ['dinheiro' => 'Dinheiro', 'pix' => 'Pix', 'debito' => 'Cartão de débito', 'credito' => 'Cartão de crédito', 'online' => 'Pago online'];

    protected static function booted(): void
    {
        static::creating(function (self $s) {
            $s->code ??= 'VD-'.Codes::random(8);
        });
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }
}
