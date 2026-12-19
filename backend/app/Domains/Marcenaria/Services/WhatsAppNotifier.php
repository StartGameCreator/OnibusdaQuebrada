<?php

namespace App\Domains\Marcenaria\Services;

use App\Domains\Marcenaria\Models\NotificationPref;
use App\Domains\Marcenaria\Models\WhatsAppOutbox;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Integrations\WhatsApp\WhatsAppGateway;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Avisos por WhatsApp (ADR-069) — preparado, desligado. Só entra na fila quando: há provedor configurado,
 * a pessoa consentiu, o evento tem modelo aprovado em `services.whatsapp.templates` e está entre os escolhidos.
 * Sem provedor, nada é gravado nem enviado (minimização de dados).
 */
class WhatsAppNotifier
{
    /** Eventos que podem virar WhatsApp e o texto da variável {{1}} do modelo. */
    public const EVENTS = [
        'mc.order' => 'Pedido atualizado',
        'mc.visit' => 'Visita ou montagem agendada',
        'mc.quote' => 'Orçamento recebido',
        'mc.rfq' => 'Nova cotação de marcenaria',
        'mc.rfq_result' => 'Resultado de cotação',
        'mc.plan' => 'Plano da marcenaria',
    ];

    public function __construct(private readonly WhatsAppGateway $gateway) {}

    public function available(): bool
    {
        return $this->gateway->configured();
    }

    public static function templateFor(string $event): ?string
    {
        $t = config("services.whatsapp.templates.{$event}");

        return is_string($t) && $t !== '' ? $t : null;
    }

    /** Texto curto, sem dado pessoal: o detalhe fica no site. */
    public static function text(string $event, array $payload): string
    {
        $base = self::EVENTS[$event] ?? 'Novidade';
        $extra = $payload['status_label'] ?? $payload['title'] ?? $payload['plan'] ?? null;

        return mb_substr($base.($extra ? ": {$extra}" : ''), 0, 120);
    }

    public function queue(string $event, array $payload, array $userIds): void
    {
        if (! isset(self::EVENTS[$event]) || ! $this->available() || ! ($template = self::templateFor($event))) {
            return;
        }
        try {
            $prefs = NotificationPref::whereIn('user_id', $userIds)->where('whatsapp_opt_in', true)->get();
            foreach ($prefs as $p) {
                if ($p->events !== null && ! in_array($event, $p->events, true)) {
                    continue;
                }
                WhatsAppOutbox::create(['user_id' => $p->user_id, 'event' => $event, 'template' => $template, 'params' => [self::text($event, $payload)], 'status' => 'queued']);
            }
        } catch (Throwable $e) {
            Log::warning('marcenaria.whatsapp_queue', ['event' => $event, 'e' => $e->getMessage()]);
        }
    }

    /** Agendado: envia a fila (até 3 tentativas). */
    public function process(int $limit = 50): int
    {
        if (! $this->available()) {
            return 0;
        }
        $n = 0;
        foreach (WhatsAppOutbox::where('status', 'queued')->orderBy('id')->limit($limit)->get() as $m) {
            $p = NotificationPref::where('user_id', $m->user_id)->first();
            if (! $p?->whatsapp_opt_in || ! $p->whatsapp_phone) {
                $m->update(['status' => 'failed', 'error' => 'sem consentimento ou telefone']);

                continue;
            }
            try {
                $r = $this->gateway->sendTemplate($p->whatsapp_phone, $m->template, (string) config('services.whatsapp.language', 'pt_BR'), $m->params ?? []);
                $m->update(['status' => 'sent', 'provider' => $this->gateway->name(), 'provider_message_id' => mb_substr($r['id'], 0, 120), 'sent_at' => now(), 'attempts' => $m->attempts + 1]);
                $n++;
            } catch (Throwable $e) {
                $m->update(['attempts' => $m->attempts + 1, 'status' => $m->attempts + 1 >= 3 ? 'failed' : 'queued', 'error' => mb_substr($e->getMessage(), 0, 300)]);
            }
        }

        return $n;
    }

    // ------------------------------------------------------------------ preferência da pessoa

    public function prefs(int $userId): array
    {
        $p = NotificationPref::where('user_id', $userId)->first();
        $phone = $p?->whatsapp_phone;

        return ['available' => $this->available(), 'opt_in' => (bool) $p?->whatsapp_opt_in, 'opt_in_at' => $p?->whatsapp_opt_in_at?->toIso8601String(),
            'phone_masked' => $phone ? substr($phone, 0, 5).str_repeat('•', max(0, strlen($phone) - 9)).substr($phone, -4) : null,
            'events' => $p?->events, 'options' => self::EVENTS];
    }

    public function save(int $userId, bool $optIn, ?string $phone, ?array $events): array
    {
        $p = NotificationPref::firstOrNew(['user_id' => $userId]);
        if ($optIn) {
            $digits = preg_replace('/\D/', '', (string) ($phone ?? '')) ?? '';
            if ($digits === '' && ! $p->whatsapp_phone) {
                throw new TrackingException('phone_required', 'Informe o número com DDD.', 422);
            }
            if ($digits !== '') {
                if (strlen($digits) === 10 || strlen($digits) === 11) {
                    $digits = '55'.$digits;
                }
                if (! preg_match('/^55\d{10,11}$/', $digits)) {
                    throw new TrackingException('phone_invalid', 'Número inválido. Use DDD + número.', 422);
                }
                $p->whatsapp_phone = '+'.$digits;
            }
            if (! $p->whatsapp_opt_in) {
                $p->whatsapp_opt_in_at = now();
            }
            $p->whatsapp_opt_in = true;
            $p->events = $events !== null ? array_values(array_intersect(array_keys(self::EVENTS), $events)) : null;
        } else {
            // sair apaga o número e cancela o que estiver na fila
            $p->whatsapp_opt_in = false;
            $p->whatsapp_opt_out_at = now();
            $p->whatsapp_phone = null;
            WhatsAppOutbox::where('user_id', $userId)->where('status', 'queued')->delete();
        }
        $p->save();

        return $this->prefs($userId);
    }
}
