<?php

namespace App\Domains\Marcenaria\Models;

use App\Domains\Geolocation\Models\Municipality;
use Illuminate\Database\Eloquent\Model;

/** Filial da marcenaria (ADR-073). Documento, endereço e telefone criptografados. */
class Branch extends Model
{
    protected $table = 'mc_branches';

    protected $fillable = ['workshop_id', 'name', 'code', 'document', 'document_masked', 'address', 'municipality_id', 'phone', 'is_main', 'active'];

    protected $hidden = ['document'];

    protected function casts(): array
    {
        return ['document' => 'encrypted', 'address' => 'encrypted', 'phone' => 'encrypted', 'is_main' => 'boolean', 'active' => 'boolean'];
    }

    public function municipality()
    {
        return $this->belongsTo(Municipality::class);
    }

    public function toApiArray(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'code' => $this->code, 'document_masked' => $this->document_masked, 'address' => $this->address, 'phone' => $this->phone,
            'municipality_id' => $this->municipality_id, 'city' => $this->municipality ? $this->municipality->name.'/'.$this->municipality->uf : null,
            'is_main' => (bool) $this->is_main, 'active' => (bool) $this->active];
    }
}
