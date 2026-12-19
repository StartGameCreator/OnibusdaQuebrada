<?php

namespace App\Domains\Marcenaria\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\Review;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\DB;

/** Reputação baseada em serviço efetivamente contratado: só avalia quem tem pedido concluído com a marcenaria. */
class ReviewService
{
    public function create(User $u, Order $o, array $d): Review
    {
        if ($o->customer_user_id !== $u->id) {
            throw new TrackingException('not_yours', 'Pedido não encontrado.', 404);
        }
        if ($o->status !== 'completed') {
            throw new TrackingException('not_completed', 'Você pode avaliar depois que o pedido for concluído.', 422);
        }
        if (Review::where('order_id', $o->id)->exists()) {
            throw new TrackingException('already_reviewed', 'Você já avaliou este pedido.', 422);
        }

        return DB::transaction(function () use ($u, $o, $d) {
            $r = Review::create(['workshop_id' => $o->workshop_id, 'order_id' => $o->id, 'customer_user_id' => $u->id, 'rating' => (int) $d['rating'],
                'quality' => $d['quality'] ?? null, 'punctuality' => $d['punctuality'] ?? null, 'communication' => $d['communication'] ?? null,
                'comment' => isset($d['comment']) ? mb_substr(trim(strip_tags($d['comment'])), 0, 2000) : null]);
            $this->recount($o->workshop_id);

            return $r;
        });
    }

    public function reply(Review $r, string $text): Review
    {
        $r->update(['reply' => mb_substr(trim(strip_tags($text)), 0, 2000), 'replied_at' => now()]);

        return $r;
    }

    public function recount(int $workshopId): void
    {
        $agg = Review::where('workshop_id', $workshopId)->where('status', 'published')->selectRaw('AVG(rating) as a, COUNT(*) as n')->first();
        Workshop::whereKey($workshopId)->update(['rating_avg' => round((float) $agg->a, 2), 'rating_count' => (int) $agg->n,
            'contracts_count' => Order::where('workshop_id', $workshopId)->where('status', 'completed')->count()]);
    }
}
