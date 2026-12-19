<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Histórico de uma chapa ou sobra (reserva, corte, transferência, descarte…). Imutável. */
class SheetEvent extends Model
{
    protected $table = 'mc_sheet_events';

    public const UPDATED_AT = null;

    protected $fillable = ['sheet_id', 'offcut_id', 'kind', 'from_status', 'to_status', 'project_id', 'from_warehouse_id', 'to_warehouse_id', 'note', 'user_id', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
