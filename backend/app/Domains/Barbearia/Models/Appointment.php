<?php

namespace App\Domains\Barbearia\Models;

use App\Domains\Barbearia\Support\Codes;
use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Appointment extends Model
{
    protected $table = 'bb_appointments';

    protected $fillable = ['code', 'shop_id', 'member_id', 'customer_user_id', 'customer_name', 'customer_phone', 'source', 'starts_at', 'ends_at', 'status', 'subtotal_cents', 'discount_cents', 'total_cents', 'deposit_cents', 'paid_cents', 'coupon_id', 'notes', 'payment_expires_at', 'cancelled_at', 'cancelled_by', 'cancel_reason', 'reminded_at'];

    protected function casts(): array
    {
        return ['customer_name' => 'encrypted', 'customer_phone' => 'encrypted', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'payment_expires_at' => 'datetime', 'cancelled_at' => 'datetime', 'reminded_at' => 'datetime'];
    }

    /** Estados que ocupam a agenda (o pendente de pagamento segura o horário até expirar). */
    public const BUSY = ['pending_payment', 'confirmed', 'in_service', 'done'];

    public const LABELS = ['pending_payment' => 'Aguardando pagamento', 'confirmed' => 'Confirmado', 'in_service' => 'Em atendimento', 'done' => 'Concluído',
        'cancelled' => 'Cancelado', 'no_show' => 'Não compareceu'];

    protected static function booted(): void
    {
        static::creating(function (self $a) {
            $a->code ??= 'BB-'.Codes::random(8);
        });
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(AppointmentItem::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(DepositPayment::class);
    }
}
