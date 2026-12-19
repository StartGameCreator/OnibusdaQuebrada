<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Cobrança do PDV no Mercado Pago (Pix QR ou maquininha Point, API de Orders — ADR-075). Só a API confirma. */
class PosCharge extends Model
{
    protected $table = 'mc_pos_charges';

    protected $fillable = ['workshop_id', 'sale_client_uuid', 'sale_id', 'register_id', 'method', 'amount_cents', 'status', 'status_detail', 'external_reference', 'idempotency_key',
        'mp_order_id', 'mp_payment_id', 'terminal_id', 'qr_code', 'qr_code_base64', 'ticket_url', 'approved_at', 'last_checked_at', 'refunded_at', 'created_by'];

    protected $hidden = ['idempotency_key'];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime', 'last_checked_at' => 'datetime', 'refunded_at' => 'datetime'];
    }
}
