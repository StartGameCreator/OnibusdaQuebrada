<?php

namespace App\Domains\Marcenaria\Models;

use App\Domains\Geolocation\Models\Municipality;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cliente no CRM de uma marcenaria (cada tenant tem os seus). */
class Customer extends Model
{
    protected $table = 'mc_customers';

    protected $fillable = ['workshop_id', 'user_id', 'name', 'email', 'phone', 'municipality_id', 'neighborhood', 'source', 'tags', 'notes', 'last_contact_at',
        'person_type', 'document', 'document_masked', 'address', 'contact_name', 'preferences'];

    protected function casts(): array
    {
        return ['email' => 'encrypted', 'phone' => 'encrypted', 'tags' => 'array', 'last_contact_at' => 'datetime', 'document' => 'encrypted', 'address' => 'encrypted', 'preferences' => 'array'];
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }
}
