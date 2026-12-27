<?php

namespace App\Console\Commands;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Company\Enums\MemberStatus;
use App\Domains\Delivery\Services\DeliveryPrivacy;
use App\Domains\Identity\Models\ConnectLink;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Services\EcosystemPrivacy;
use App\Domains\Mecanica\Services\MechanicPrivacy;
use App\Domains\Tracking\Models\OperationalSession;
use App\Domains\Tracking\Services\OperationalSessionService;
use App\Domains\Tv\Services\TvPrivacy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * LGPD — efetiva pedidos de exclusão de conta após o prazo de análise:
 * anonimiza os dados pessoais (nome, e-mail, foto, telefone, Google ID), encerra sessões e
 * dispositivos e revoga vínculos. O que sai de cada site está em EcosystemPrivacy, MechanicPrivacy, DeliveryPrivacy e TvPrivacy. Registros operacionais (viagens, posições do VEÍCULO) são
 * mantidos sem identificação pessoal, pelo tempo da política de retenção.
 * O prazo e as hipóteses de guarda obrigatória devem ser validados pelo encarregado de dados.
 */
class ProcessDeletionRequestsCommand extends Command
{
    protected $signature = 'onibus:process-deletions {--days=15 : prazo de análise após o pedido} {--dry-run} {--again : repassa também as contas já excluídas, para limpar o que uma versão antiga deixou}';

    protected $description = 'Anonimiza contas com pedido de exclusão (LGPD)';

    public function handle(OperationalSessionService $sessions, AuditLogger $audit): int
    {
        $users = User::when($this->option('again'), fn ($q) => $q->withTrashed())->whereNotNull('deletion_requested_at')
            ->where('deletion_requested_at', '<=', now()->subDays((int) $this->option('days')))
            ->get();

        foreach ($users as $user) {
            if ($this->option('dry-run')) {
                $this->line("Seria anonimizado: usuário #{$user->id}");

                continue;
            }

            DB::transaction(function () use ($user, $sessions, $audit) {
                OperationalSession::active()->where('user_id', $user->id)->get()->each(fn ($s) => $sessions->end($s, 'account_deleted'));
                $user->tokens()->delete();
                $user->memberships()->update(['status' => MemberStatus::Revoked->value, 'employee_code' => null]);
                $user->roles()->detach();
                ConnectLink::where('user_id', $user->id)->delete();
                app(MechanicPrivacy::class)->forget($user);
                app(DeliveryPrivacy::class)->forget($user);
                app(TvPrivacy::class)->forget($user);
                app(EcosystemPrivacy::class)->forget($user);

                $user->forceFill([
                    'name' => 'Usuário removido',
                    'email' => "removido+{$user->id}@anonimo.invalid",
                    'google_id' => null,
                    'avatar_url' => null,
                    'phone' => null,
                    'password' => null,
                    'remember_token' => null,
                    'status' => 'suspended',
                ])->save();
                $user->delete(); // soft delete: impede novo login com a conta

                $audit->log('lgpd.account_anonymized', $user, [], null);
            });
            $this->info("Usuário #{$user->id} anonimizado.");
        }

        $this->info($users->count().' pedido(s) processado(s).');

        return self::SUCCESS;
    }
}
