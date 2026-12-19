<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Carteira pré-paga (marcenaria ou cliente). Recarga só pela equipe, depois de receber. */
class Wallet extends Model
{
    protected $table = 'mc_wallets';

    protected $fillable = ['owner_type', 'owner_id', 'balance_cents'];
}
