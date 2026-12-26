<?php

namespace App\Domains\Tv\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Tv\Models\TvHistory;
use Illuminate\Support\Facades\DB;

/** LGPD: histórico e lista da pessoa somem com a conta (chamado por onibus:process-deletions). O programa cadastrado fica, sem o nome. */
class TvPrivacy
{
    public function forget(User $u): void
    {
        TvHistory::where('user_id', $u->id)->delete();
        DB::table('tv_watchlist')->where('user_id', $u->id)->delete();
    }
}
