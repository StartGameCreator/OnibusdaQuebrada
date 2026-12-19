<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Fornecedor da marcenaria (privado; pode apontar para o fornecedor da plataforma). Documento, telefone e e-mail criptografados. */
class Vendor extends Model
{
    protected $table = 'mc_vendors';

    protected $fillable = ['workshop_id', 'supplier_id', 'name', 'document', 'document_masked', 'document_hash', 'contact_name', 'phone', 'email', 'city', 'payment_terms', 'lead_time_days', 'notes', 'rating_sum', 'rating_count', 'active'];

    protected $hidden = ['document', 'document_hash'];

    protected function casts(): array
    {
        return ['document' => 'encrypted', 'phone' => 'encrypted', 'email' => 'encrypted', 'active' => 'boolean'];
    }
}
