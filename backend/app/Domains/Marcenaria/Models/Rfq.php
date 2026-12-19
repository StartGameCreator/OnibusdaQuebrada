<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Cotação enviada pela marcenaria a fornecedores (itens sem preço da marcenaria nem dados do cliente). */
class Rfq extends Model
{
    protected $table = 'mc_rfqs';

    protected $fillable = ['code', 'title', 'workshop_id', 'project_version_id', 'items', 'kinds', 'supplier_ids', 'uf', 'notes', 'created_by_user_id', 'status', 'closes_at',
        'winner_response_id', 'received_at', 'payable_id'];

    protected function casts(): array
    {
        return ['items' => 'array', 'kinds' => 'array', 'supplier_ids' => 'array', 'closes_at' => 'datetime', 'received_at' => 'datetime'];
    }

    public function responses(): HasMany
    {
        return $this->hasMany(RfqResponse::class, 'rfq_id');
    }

    public function workshop()
    {
        return $this->belongsTo(Workshop::class, 'workshop_id');
    }

    public function isOpen(): bool
    {
        return $this->status === 'open' && (! $this->closes_at || $this->closes_at->isFuture());
    }

    /** O fornecedor pode ver/responder? Convite direto, ou aberta para a área e a região dele. */
    public function visibleTo(Supplier $s): bool
    {
        if ($s->status !== 'active') {
            return false;
        }
        if ($this->supplier_ids) {
            return in_array($s->id, $this->supplier_ids, true);
        }

        return (bool) array_intersect($this->kinds ?? [], $s->allKinds()) && $s->covers($this->uf);
    }
}
