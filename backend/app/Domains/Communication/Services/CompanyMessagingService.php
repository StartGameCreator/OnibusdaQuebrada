<?php

namespace App\Domains\Communication\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Communication\Events\MessageSent;
use App\Domains\Communication\Models\Conversation;
use App\Domains\Communication\Models\Message;
use App\Domains\Company\Enums\MemberPosition;
use App\Domains\Company\Enums\MemberStatus;
use App\Domains\Company\Models\Company;
use App\Domains\Company\Models\CompanyMember;
use App\Domains\Identity\Models\User;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Domains\Tracking\Models\OperationalSession;
use App\Domains\Tracking\Support\StoppedGuard;
use Illuminate\Support\Facades\DB;

/**
 * Mensagens entre a central da empresa e seus motoristas/cobradores.
 * O profissional só ESCREVE com o ônibus parado; a tela dele só exibe o texto quando parado.
 */
final class CompanyMessagingService
{
    /** Respostas prontas para o motorista (um toque, sem digitar). */
    public const QUICK_REPLIES = [
        'Ok, entendido.',
        'Estou parado no ponto.',
        'Trânsito lento no trecho.',
        'Cheguei ao terminal.',
        'Preciso de ajuda, me liguem.',
    ];

    public function __construct(
        private readonly StoppedGuard $stopped,
        private readonly AuditLogger $audit,
    ) {}

    public function conversation(Company $company, int $driverUserId): Conversation
    {
        return Conversation::firstOrCreate(['company_id' => $company->id, 'driver_user_id' => $driverUserId]);
    }

    /**
     * Central → um profissional, ou → todos os profissionais aprovados (comunicado).
     *
     * @return list<Message>
     */
    public function sendFromCompany(Company $company, User $sender, string $body, ?int $driverUserId): array
    {
        $operators = CompanyMember::where('company_id', $company->id)
            ->where('status', MemberStatus::Approved->value)
            ->whereIn('position', MemberPosition::operators())
            ->pluck('user_id');

        if ($driverUserId !== null && ! $operators->contains($driverUserId)) {
            throw new TrackingException('not_company_operator', 'Este profissional não tem vínculo aprovado com a empresa.', 422);
        }

        $targets = $driverUserId !== null ? collect([$driverUserId]) : $operators;
        $broadcast = $driverUserId === null;

        $messages = DB::transaction(fn () => $targets->map(function (int $userId) use ($company, $sender, $body, $broadcast) {
            $conv = $this->conversation($company, $userId);
            $msg = $conv->messages()->create([
                'sender_user_id' => $sender->id,
                'sender_side' => 'company',
                'body' => $body,
                'is_broadcast' => $broadcast,
            ]);
            $conv->update(['last_message_at' => now()]);

            return $msg;
        })->all());

        foreach ($messages as $m) {
            MessageSent::dispatch($m, $company->id, $m->conversation->driver_user_id);
        }
        $this->audit->log($broadcast ? 'message.broadcast' : 'message.sent', $company, ['recipients' => count($messages)], $sender->id);

        return $messages;
    }

    /** Profissional → central. Exige vínculo aprovado e veículo parado. */
    public function sendFromDriver(User $driver, Company $company, string $body, bool $quick, ?float $clientSpeedKmh): Message
    {
        if (! $driver->belongsToCompany($company, MemberPosition::operators())) {
            throw new TrackingException('not_company_operator', 'Você não tem vínculo aprovado com esta empresa.', 403);
        }

        $session = OperationalSession::active()->where('user_id', $driver->id)->first();
        $this->stopped->assert($session, $clientSpeedKmh, 'envie mensagens');

        $conv = $this->conversation($company, $driver->id);
        $msg = $conv->messages()->create([
            'sender_user_id' => $driver->id,
            'sender_side' => 'driver',
            'body' => $body,
            'is_quick_reply' => $quick,
        ]);
        $conv->update(['last_message_at' => now()]);
        MessageSent::dispatch($msg, $company->id, $driver->id);

        return $msg;
    }

    /** Aviso automático gerado por regra da empresa (sem remetente humano). */
    public function sendAutomatic(Company $company, int $driverUserId, string $body): Message
    {
        $conv = $this->conversation($company, $driverUserId);
        $msg = $conv->messages()->create([
            'sender_user_id' => null,
            'sender_side' => 'company',
            'body' => $body,
            'is_automatic' => true,
        ]);
        $conv->update(['last_message_at' => now()]);
        MessageSent::dispatch($msg, $company->id, $driverUserId);

        return $msg;
    }

    /** Marca como lidas as mensagens que vieram do outro lado. */
    public function markRead(Conversation $conv, string $readerSide): void
    {
        $conv->messages()
            ->where('sender_side', $readerSide === 'company' ? 'driver' : 'company')
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }
}
