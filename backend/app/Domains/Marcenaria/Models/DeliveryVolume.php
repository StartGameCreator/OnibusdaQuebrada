<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Volume da entrega (etiqueta VOL-). */
class DeliveryVolume extends Model
{
    protected $table = 'mc_delivery_volumes';

    public $timestamps = false;

    protected $fillable = ['delivery_id', 'code', 'description', 'piece_uids', 'loaded_at', 'delivered_at', 'damaged'];

    protected function casts(): array
    {
        return ['piece_uids' => 'array', 'loaded_at' => 'datetime', 'delivered_at' => 'datetime', 'damaged' => 'boolean'];
    }
}
