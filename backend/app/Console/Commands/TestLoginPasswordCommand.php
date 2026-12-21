<?php

namespace App\Console\Commands;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Api\V1\Auth\DevEmailLoginController;
use Illuminate\Console\Command;

/**
 * Define (ou remove) a senha do acesso de teste de uma conta da lista TEST_LOGIN_EMAILS.
 * A senha é digitada aqui, sem aparecer na tela, e gravada só como hash. Nunca cria conta.
 *
 *   php artisan auth:test-login-password pessoa@exemplo.com
 *   php artisan auth:test-login-password pessoa@exemplo.com --remove
 */
class TestLoginPasswordCommand extends Command
{
    protected $signature = 'auth:test-login-password {email} {--remove : apaga a senha (a conta volta a entrar só pelo Google)}';

    protected $description = 'Define a senha do acesso de teste (só para e-mails de TEST_LOGIN_EMAILS)';

    public function handle(AuditLogger $audit): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();
        if (! $user) {
            $this->error('Conta não encontrada. Ela precisa existir antes (ex.: ONIBUS_SUPERADMIN_EMAIL + db:seed --class=SuperAdminSeeder).');

            return self::FAILURE;
        }

        if ($this->option('remove')) {
            $user->forceFill(['password' => null])->save();
            $audit->log('identity.test_login_password_removed', $user);
            $this->info('Senha removida.');

            return self::SUCCESS;
        }

        if (! in_array($email, DevEmailLoginController::testEmails(), true)) {
            $this->error('Este e-mail não está em TEST_LOGIN_EMAILS no .env (rode php artisan config:cache depois de mudar).');

            return self::FAILURE;
        }

        $password = (string) $this->secret('Nova senha (mínimo 10 caracteres)');
        if (mb_strlen($password) < 10) {
            $this->error('Senha curta demais.');

            return self::FAILURE;
        }
        if ($password !== (string) $this->secret('Repita a senha')) {
            $this->error('As senhas não conferem.');

            return self::FAILURE;
        }

        $user->forceFill(['password' => $password])->save(); // cast "hashed" no modelo
        $audit->log('identity.test_login_password_set', $user);
        $this->info('Senha definida. Entre pelo botão "Entrar com Google" de qualquer site.');

        return self::SUCCESS;
    }
}
