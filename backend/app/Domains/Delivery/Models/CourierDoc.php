<?php

namespace App\Domains\Delivery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Documento em disco privado: o arquivo é apagado depois da decisão da equipe. */
class CourierDoc extends Model
{
    protected $table = 'dl_courier_docs';

    protected $hidden = ['path'];

    protected $fillable = ['courier_id', 'kind', 'path', 'mime', 'status'];

    public function courier(): BelongsTo
    {
        return $this->belongsTo(Courier::class);
    }
}
