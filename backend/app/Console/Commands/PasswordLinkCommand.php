<?php

namespace App\Console\Commands;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Services\PasswordLinkService;
use App\Http\Controllers\Api\V1\Auth\DevEmailLoginController;
use Illuminate\Console\Command;

/** Gera o link de uso único para a pessoa cadastrar a própria senha. Nunca cria conta. */
class PasswordLinkCommand extends Command
{
    protected $signature = 'auth:password-link {email}';

    protected $description = 'Gera um link de uso único para cadastrar a senha (só e-mails de TEST_LOGIN_EMAILS)';

    public function handle(PasswordLinkService $links): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();
        if (! $user || ! DevEmailLoginController::allowsPassword($user)) {
            $this->error('Esta conta não pode ter senha: precisa existir, estar ativa e na lista TEST_LOGIN_EMAILS (com o Google ligado, também ser superadmin).');

            return self::FAILURE;
        }

        $this->line($links->issue($user));
        $this->info('Vale por '.PasswordLinkService::MINUTES.' minutos e só uma vez. Entregue apenas à própria pessoa.');

        return self::SUCCESS;
    }
}
