<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

class QuoteItem extends Model
{
    protected $table = 'mc_quote_items';

    public $timestamps = false;

    protected $fillable = ['quote_id', 'kind', 'description', 'quantity', 'unit', 'unit_price_cents', 'total_cents', 'ref_type', 'ref_id', 'position'];
}
