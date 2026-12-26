<?php

namespace App\Domains\Mecanica\Services;

use App\Domains\Mecanica\Jobs\SendNoticeEmail;
use App\Domains\Mecanica\Models\Booking;
use App\Domains\Mecanica\Models\Notification;
use App\Domains\Messenger\Events\MessengerEvent;
use App\Integrations\WhatsApp\WhatsAppGateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Avisos do agendamento por canal, com a situação de verdade: "sent" só depois que o servidor de e-mail aceitou;
 * "unavailable" quando o canal não está configurado. WhatsApp automático não existe enquanto não houver provedor
 * oficial testado, consentimento e modelo aprovado: fica registrado como indisponível.
 */
class MeNotifier
{
    /** evento => [título para o cliente, texto para o cliente, título para a oficina | null]. {o} oficina, {s} serviço, {q} quando, {m} motivo */
    private const EVENTS = [
        'received' => ['Pedido enviado', 'A oficina {o} recebeu seu pedido de {s} para {q}. Aguarde a confirmação.', 'Novo pedido de agendamento'],
        'confirmed' => ['Agendamento confirmado', '{o} confirmou {s} para {q}.', 'Novo agendamento confirmado'],
        'reminder' => ['Lembrete do agendamento', '{s} em {o}: {q}.', null],
        'rescheduled' => ['Horário alterado', '{s} em {o} mudou para {q}.', 'Cliente pediu outro horário'],
        'cancelled' => ['Agendamento cancelado', '{s} em {o}, {q}, foi cancelado. {m}', 'Cliente cancelou'],
        'refused' => ['Pedido não aceito', '{o} não pôde atender {s} em {q}. {m}', null],
        'done' => ['Serviço concluído', '{o} concluiu {s}. Conte como foi: sua avaliação ajuda outros motoristas.', null],
    ];

    public function __construct(private readonly WhatsAppGateway $whatsapp) {}

    /** Chamar depois do commit. $by = customer | workshop | system: quem fez a ação não recebe o próprio aviso como novidade. */
    public function booking(Booking $b, string $event, string $by): void
    {
        [$title, $text, $staffTitle] = self::EVENTS[$event];
        $w = $b->workshop;
        $when = $b->starts_at->copy()->tz($w->timezone)->format('d/m/Y \à\s H:i');
        $vars = ['{o}' => $w->name, '{s}' => $b->service_name, '{q}' => $when, '{m}' => $b->reason ? "Motivo: {$b->reason}" : ''];
        $body = trim(strtr($text, $vars));
        $link = MeView::trackPath($b);

        if ($b->customer_user_id) {
            $this->store($b, $b->customer_user_id, $event, 'internal', $title, $body, $link, 'delivered');
            $this->live([$b->customer_user_id], $title);
        }
        if ($b->customer_email) {
            $this->email($this->store($b, $b->customer_user_id, $event, 'email', $title, $body, $link, $this->mailReady() ? 'queued' : 'unavailable'));
        }
        if ($b->customer_whatsapp && ! $this->whatsapp->configured()) {
            $this->store($b, $b->customer_user_id, $event, 'whatsapp', $title, $body, $link, 'unavailable');
        }
        if ($staffTitle && $by === 'customer') {
            $ids = MeAccess::notifyIds($w->id);
            foreach ($ids as $id) {
                $this->store($b, $id, $event, 'internal', $staffTitle, "{$b->service_name}, {$when}.", "/painel/{$w->id}?aba=agenda&agendamento={$b->id}", 'delivered');
            }
            $this->live($ids, $staffTitle);
            if ($w->email) {
                $n = $this->store($b, null, $event, 'email', $staffTitle, "{$b->service_name}, {$when}. Abra o painel para responder.", "/painel/{$w->id}?aba=agenda&agendamento={$b->id}", $this->mailReady() ? 'queued' : 'unavailable');
                $this->email($n);
            }
        }
    }

    private function store(Booking $b, ?int $userId, string $event, string $channel, string $title, string $body, string $link, string $status): Notification
    {
        return Notification::create(['workshop_id' => $b->workshop_id, 'booking_id' => $b->id, 'user_id' => $userId, 'event' => $event, 'channel' => $channel, 'title' => mb_substr($title, 0, 120), 'body' => mb_substr($body, 0, 500),
            'link' => $link, 'status' => $status, 'created_at' => now()]);
    }

    /** E-mail de verdade só com servidor e remetente configurados (o modo "log" não envia nada). */
    public function mailReady(): bool
    {
        return ! in_array(config('mail.default'), ['log', 'null', null], true) && filter_var(config('mail.from.address'), FILTER_VALIDATE_EMAIL) && config('mail.from.address') !== 'hello@example.com';
    }

    private function email(Notification $n): void
    {
        $n->status === 'queued' && SendNoticeEmail::dispatch($n->id);
    }

    public function deliver(Notification $n): void
    {
        // Aviso com link do painel vai para a oficina; o resto, para o cliente
        $to = str_starts_with((string) $n->link, '/painel/') ? $n->booking?->workshop?->email : $n->booking?->customer_email;
        if (! $to) {
            $n->update(['status' => 'failed', 'error' => 'Sem endereço de e-mail.']);

            return;
        }
        $e = fn (string $v) => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = '<div style="font-family:Arial,sans-serif;max-width:480px;margin:auto;color:#171717"><p style="background:#FFD500;padding:12px 16px;font-weight:bold;margin:0">Mecânicos da Quebrada</p><h2>'.$e($n->title).'</h2><p>'.$e($n->body).'</p>'
            .'<p><a href="'.$e(MeView::site((string) $n->link)).'" style="background:#171717;color:#fff;padding:12px 18px;text-decoration:none;border-radius:8px;display:inline-block">Ver agendamento</a></p>'
            .'<p style="color:#555;font-size:13px">Você recebeu este e-mail por causa de um agendamento. O link é pessoal: não encaminhe.</p></div>';
        try {
            Mail::html($html, fn ($m) => $m->to($to)->subject($n->title.' · Mecânicos da Quebrada'));
            $n->update(['status' => 'sent', 'sent_at' => now()]);
        } catch (Throwable $ex) {
            Log::warning('mecanicos.email', ['notice' => $n->id, 'e' => $ex::class]);
            $n->update(['status' => 'failed', 'error' => 'O servidor de e-mail recusou o envio.']);
        }
    }

    private function live(array $ids, string $title): void
    {
        try {
            $ids && event(new MessengerEvent('me.notice', ['title' => $title], $ids));
        } catch (Throwable $e) {
            Log::warning('mecanicos.notify', ['e' => $e->getMessage()]);
        }
    }

    /** Aviso é registro de trabalho, não arquivo: some depois de 6 meses. */
    public function prune(): void
    {
        DB::table('me_notifications')->where('created_at', '<', now()->subMonths(6))->delete();
    }
}
