<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Oportunidade (negócio) no funil, ligada ao cliente, ao pedido do marketplace e ao projeto. */
class CrmDeal extends Model
{
    protected $table = 'mc_crm_deals';

    protected $fillable = ['workshop_id', 'pipeline_id', 'stage_id', 'customer_id', 'quote_request_id', 'project_id', 'title', 'value_cents', 'source', 'owner_user_id', 'expected_close_on', 'lost_reason', 'position', 'closed_at'];

    protected function casts(): array
    {
        return ['expected_close_on' => 'date', 'closed_at' => 'datetime'];
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }
}
