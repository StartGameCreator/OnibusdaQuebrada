<?php

namespace App\Domains\Marcenaria\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Models\Customer;
use App\Domains\Marcenaria\Models\QuoteRequest;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\DB;

/** Pedido de orçamento pela vitrine → lead no CRM da marcenaria + conversa. */
class QuoteRequestService
{
    public function __construct(
        private readonly ConversationService $chat,
        private readonly WorkshopAccess $access,
        private readonly McNotifier $notify,
        private readonly PlatformSettings $settings,
        private readonly AuditLogger $audit,
    ) {}

    public function create(User $u, Workshop $w, array $d): QuoteRequest
    {
        if (! $w->isPublic() || ! $w->accepting_orders) {
            throw new TrackingException('not_accepting', 'Esta marcenaria não está recebendo pedidos agora.', 422);
        }
        if ($w->members()->where('user_id', $u->id)->exists()) {
            throw new TrackingException('own_workshop', 'Você faz parte desta marcenaria.', 422);
        }
        $limit = $this->settings->int('quote_requests_per_day') ?? (int) config('onibus.marcenaria.quote_requests_per_day');
        if (QuoteRequest::where('customer_user_id', $u->id)->where('created_at', '>=', now()->subDay())->count() >= $limit) {
            throw new TrackingException('too_many', 'Você já fez muitos pedidos hoje. Tente amanhã.', 429);
        }
        if (QuoteRequest::where('customer_user_id', $u->id)->where('workshop_id', $w->id)->whereIn('status', ['new', 'contacted', 'visit_scheduled'])->count() >= 3) {
            throw new TrackingException('open_requests', 'Você já tem pedidos em aberto com esta marcenaria. Continue pela conversa.', 422);
        }
        $qr = DB::transaction(function () use ($u, $w, $d) {
            $customer = Customer::firstOrCreate(['workshop_id' => $w->id, 'user_id' => $u->id], [
                'name' => mb_substr((string) $u->name, 0, 120) ?: 'Cliente', 'email' => $u->email, 'source' => 'marketplace',
                'municipality_id' => $d['municipality_id'] ?? null, 'neighborhood' => $d['neighborhood'] ?? null,
            ]);
            $customer->update(['last_contact_at' => now()]);
            $qr = QuoteRequest::create([
                'workshop_id' => $w->id, 'customer_user_id' => $u->id, 'customer_id' => $customer->id, 'title' => trim($d['title']),
                'description' => trim(strip_tags($d['description'])), 'category' => $d['category'] ?? null, 'budget_range' => $d['budget_range'] ?? null,
                'municipality_id' => $d['municipality_id'] ?? null, 'neighborhood' => $d['neighborhood'] ?? null, 'desired_date' => $d['desired_date'] ?? null, 'status' => 'new',
            ]);
            $c = $this->chat->open($w->id, $u->id, 'quote_request', $qr->id, $qr->title);
            $this->chat->send($c, $u, 'customer', "Pedido de orçamento: {$qr->title}\n\n{$qr->description}");

            return $qr;
        });
        $this->notify->send('mc.lead', ['workshop_id' => $w->id, 'quote_request' => $qr->toApiArray()], $this->access->notifyIds($w->id, 'leads.view'));

        return $qr;
    }

    public function setStatus(QuoteRequest $qr, string $status, ?string $reason, int $userId): QuoteRequest
    {
        if (! isset(McCatalog::LEAD_STATUS[$status]) || $status === 'cancelled') {
            throw new TrackingException('invalid_status', 'Situação inválida.', 422);
        }
        if ($qr->status === 'cancelled') {
            throw new TrackingException('cancelled', 'O cliente cancelou este pedido.', 422);
        }
        $qr->update(['status' => $status, 'lost_reason' => $status === 'lost' ? ($reason ? mb_substr($reason, 0, 200) : null) : null]);
        $this->audit->log('marcenaria.lead_status', $qr, ['status' => $status], $userId);
        $this->notify->send('mc.lead_status', ['quote_request_id' => $qr->id, 'status' => $status], [$qr->customer_user_id]);

        return $qr;
    }

    public function cancelByCustomer(QuoteRequest $qr): QuoteRequest
    {
        if (in_array($qr->status, ['won', 'lost', 'cancelled'], true)) {
            throw new TrackingException('closed', 'Este pedido já foi encerrado.', 422);
        }
        $qr->update(['status' => 'cancelled']);
        $this->notify->send('mc.lead_status', ['quote_request_id' => $qr->id, 'status' => 'cancelled'], $this->access->notifyIds($qr->workshop_id, 'leads.view'));

        return $qr;
    }
}
