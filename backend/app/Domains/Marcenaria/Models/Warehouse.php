<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Depósito (ADR-073): geral, chapas, sobras, mostruário ou veículo. */
class Warehouse extends Model
{
    protected $table = 'mc_warehouses';

    protected $fillable = ['workshop_id', 'branch_id', 'name', 'code', 'kind', 'is_default', 'active'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'active' => 'boolean'];
    }

    public function toApiArray(): array
    {
        return ['id' => $this->id, 'branch_id' => $this->branch_id, 'name' => $this->name, 'code' => $this->code, 'kind' => $this->kind, 'is_default' => (bool) $this->is_default, 'active' => (bool) $this->active];
    }
}
