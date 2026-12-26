<?php

namespace App\Domains\Mecanica\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Mecanica\Models\Booking;
use App\Domains\Mecanica\Models\GoogleConnection;
use App\Domains\Mecanica\Models\Member;
use App\Domains\Mecanica\Models\Notification;
use App\Domains\Mecanica\Models\Report;
use App\Domains\Mecanica\Models\Review;
use App\Domains\Mecanica\Models\Workshop;
use App\Domains\Mecanica\Support\MeCatalog;

/** LGPD: o que sai do Mecânicos quando a conta é excluída (chamado por onibus:process-deletions). */
class MechanicPrivacy
{
    public function __construct(private readonly BookingService $bookings, private readonly GoogleAgenda $agenda, private readonly ReviewService $reviews) {}

    public function forget(User $u): void
    {
        foreach (Booking::with('workshop')->where('customer_user_id', $u->id)->get() as $b) {
            if (in_array($b->status, Booking::HOLDS, true)) {
                $b->update(['status' => 'cancelled', 'closed_by' => 'customer']);
            }
            $this->bookings->anonymize($b);
        }
        $shops = Review::where('user_id', $u->id)->pluck('workshop_id');
        Review::where('user_id', $u->id)->delete();
        $shops->each(fn ($id) => $this->reviews->recompute((int) $id));
        Report::where('user_id', $u->id)->delete();
        Notification::where('user_id', $u->id)->delete();
        foreach (Workshop::withTrashed()->where('owner_user_id', $u->id)->get() as $w) {
            foreach (GoogleConnection::where('workshop_id', $w->id)->pluck('purpose') as $p) {
                $this->agenda->disconnect($w, $p, $u->id);
            }
            $w->forceFill(['legal_name' => null, 'responsible_name' => null, 'document' => null, 'document_hash' => null, 'email' => null, 'phone' => null, 'whatsapp' => null, 'google_place_id' => null, 'google_state' => 'none', 'booking_enabled' => false])->save();
            $w->trashed() || $w->delete();
        }
        Member::where('user_id', $u->id)->orWhere('invited_email', mb_strtolower((string) $u->email))->delete();
        GoogleConnection::where('email_hash', MeCatalog::hash('email', mb_strtolower((string) $u->email)))->get()->each(fn ($c) => $this->agenda->disconnect(Workshop::withTrashed()->find($c->workshop_id), $c->purpose, $u->id));
        WorkshopService::forgetCache();
    }
}
