<?php

namespace App\Domains\Marcenaria\Models;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Marcenaria\Support\McCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Fornecedor (seção 20). Documento e telefone criptografados; só o mascarado aparece. */
class Supplier extends Model
{
    use SoftDeletes;

    protected $table = 'mc_suppliers';

    protected $fillable = ['owner_user_id', 'kind', 'kinds', 'slug', 'name', 'document', 'document_masked', 'about', 'contact_phone', 'contact_email', 'website',
        'municipality_id', 'coverage', 'status', 'review_note', 'rating_avg', 'rating_count'];

    protected $hidden = ['document', 'contact_phone'];

    protected function casts(): array
    {
        return ['kinds' => 'array', 'coverage' => 'array', 'document' => 'encrypted', 'contact_phone' => 'encrypted', 'rating_avg' => 'float'];
    }

    public function municipality()
    {
        return $this->belongsTo(Municipality::class);
    }

    /** Todas as áreas (principal + extras), sem repetir. */
    public function allKinds(): array
    {
        return array_values(array_unique(array_filter([$this->kind, ...($this->kinds ?? [])])));
    }

    /** Atende a UF? Cobertura vazia = Brasil todo. */
    public function covers(?string $uf): bool
    {
        $c = $this->coverage['ufs'] ?? [];

        return ! $c || ! $uf || in_array($uf, $c, true);
    }

    public function toApiArray(bool $contact = false, bool $owner = false): array
    {
        return ['id' => $this->id, 'slug' => $this->slug, 'name' => $this->name, 'kinds' => $this->allKinds(),
            'kinds_label' => array_map(fn ($k) => McCatalog::SUPPLIER_KINDS[$k] ?? $k, $this->allKinds()), 'about' => $this->about,
            'city' => $this->municipality ? $this->municipality->name.'/'.$this->municipality->uf : null, 'coverage' => $this->coverage['ufs'] ?? [],
            'status' => $this->status, 'document_masked' => $this->document_masked, 'website' => $this->website, 'rating_avg' => $this->rating_avg, 'rating_count' => (int) $this->rating_count]
            + ($contact || $owner ? ['contact_phone' => $this->contact_phone, 'contact_email' => $this->contact_email] : [])
            + ($owner ? ['review_note' => $this->review_note, 'municipality_id' => $this->municipality_id] : []);
    }
}
