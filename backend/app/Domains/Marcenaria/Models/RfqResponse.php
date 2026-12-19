<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

class RfqResponse extends Model
{
    protected $table = 'mc_rfq_responses';

    protected $fillable = ['rfq_id', 'supplier_id', 'items', 'total_cents', 'delivery_days', 'valid_until', 'status', 'notes', 'user_id'];

    protected function casts(): array
    {
        return ['items' => 'array', 'valid_until' => 'date'];
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class, 'supplier_id')->withTrashed();
    }

    public function rfq()
    {
        return $this->belongsTo(Rfq::class, 'rfq_id');
    }
}
