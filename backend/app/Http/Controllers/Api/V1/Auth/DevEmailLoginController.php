<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Services\GoogleLoginService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;

/**
 * Entrada por e-mail enquanto o login Google não está configurado (GOOGLE_CLIENT_ID vazio). Dois modos:
 *
 * 1) Desenvolvimento: APP_ENV=local e acesso da própria máquina. Sem senha; qualquer e-mail entra
 *    (a conta é criada como passageiro, igual ao Google).
 * 2) Acesso de teste (qualquer ambiente): só os e-mails listados em TEST_LOGIN_EMAILS, com a senha
 *    definida no servidor por `php artisan auth:test-login-password`. Nunca cria conta, não diz se o
 *    e-mail existe e tem limite de tentativas na rota. Some sozinho quando o Google é configurado.
 *
 * Fora desses casos as rotas respondem 404.
 */
class DevEmailLoginController extends Controller
{
    public function __construct(private readonly GoogleLoginService $login) {}

    public static function enabled(Request $request): bool
    {
        return self::localMode($request) || self::testMode();
    }

    public static function localMode(Request $request): bool
    {
        return app()->environment('local')
            && ! config('services.google.client_id')
            && in_array($request->ip(), ['127.0.0.1', '::1'], true);
    }

    public static function testMode(): bool
    {
        return ! config('services.google.client_id') && self::testEmails() !== [];
    }

    /** @return list<string> e-mails (minúsculos) liberados para o acesso de teste */
    public static function testEmails(): array
    {
        $raw = (string) config('services.test_login.emails', '');

        return array_values(array_filter(array_map(fn ($e) => mb_strtolower(trim($e)), explode(',', $raw))));
    }

    /** GET /api/v1/auth/dev-email?app=... — formulário simples (o "Entrar com Google" dos sites cai aqui). */
    public function show(Request $request): Response
    {
        abort_unless(self::enabled($request), 404);
        $app = $this->app($request);
        $action = e(route('api.v1.auth.dev-email.store'));
        $local = self::localMode($request);

        $erro = match ($request->query('erro')) {
            null => '',
            'senha' => '<p class="err">E-mail ou senha não conferem.</p>',
            default => '<p class="err">Informe um e-mail válido.</p>',
        };
        $tag = $local ? 'MODO DESENVOLVIMENTO' : 'ACESSO DE TESTE';
        $texto = $local
            ? 'O login Google ainda não está configurado nesta máquina. Esta tela só existe no ambiente local e some quando o GOOGLE_CLIENT_ID for preenchido.'
            : 'O login Google ainda não está configurado. Só contas de teste liberadas pela equipe entram aqui. Esta tela some quando o GOOGLE_CLIENT_ID for preenchido.';
        $senha = $local ? '' : '<input type="password" name="password" required placeholder="senha" autocomplete="current-password">';

        $html = <<<HTML
<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex"><title>Entrar com e-mail</title>
<style>body{font-family:system-ui,sans-serif;background:#111;color:#eee;display:grid;place-items:center;min-height:100vh;margin:0}
form{background:#1d1d1d;padding:24px;border-radius:16px;width:min(22rem,90vw)}h1{font-size:1.2rem;margin:0 0 4px}
.tag{display:inline-block;background:#f5b400;color:#111;font-weight:700;font-size:.7rem;padding:2px 8px;border-radius:99px}
p{font-size:.85rem;color:#bbb}input,button{width:100%;box-sizing:border-box;padding:12px;border-radius:10px;font-size:1rem;margin-top:8px}
input{border:1px solid #444;background:#111;color:#eee}button{border:0;background:#f5b400;color:#111;font-weight:700;cursor:pointer}.err{color:#ff8a80}</style></head>
<body><form method="post" action="{$action}">
<span class="tag">{$tag}</span>
<h1>Entrar com e-mail</h1>
<p>{$texto}</p>
{$erro}
<input type="hidden" name="app" value="{$app}">
<input type="email" name="email" required autofocus placeholder="seu@email.com" autocomplete="email">
{$senha}
<button type="submit">Entrar</button>
</form></body></html>
HTML;

        return response($html, 200, ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store', 'X-Frame-Options' => 'DENY']);
    }

    /** POST /api/v1/auth/dev-email {email, password?, app} — mesmo fim do Google: código de uso único em /auth/retorno. */
    public function store(Request $request): RedirectResponse
    {
        abort_unless(self::enabled($request), 404);
        $app = $this->app($request);

        $email = mb_strtolower(trim((string) $request->input('email')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 191) {
            return redirect()->route('api.v1.auth.dev-email.show', ['app' => $app, 'erro' => 1]);
        }

        if (self::localMode($request)) {
            $user = $this->login->resolveDevEmailUser($email);
            app(AuditLogger::class)->log('identity.dev_email_login', $user, ['app' => $app]);
        } else {
            $user = $this->checkTestLogin($email, (string) $request->input('password'));
            if (! $user) {
                app(AuditLogger::class)->log('identity.test_login_failed', null, ['app' => $app, 'email_hash' => hash('sha256', $email)]);

                return redirect()->route('api.v1.auth.dev-email.show', ['app' => $app, 'erro' => 'senha']);
            }
            $user->forceFill(['last_login_at' => now()])->save();
            app(AuditLogger::class)->log('identity.test_login', $user, ['app' => $app]);
        }

        $code = $this->login->issueExchangeCode($user);

        return redirect()->away(GoogleAuthController::front($app).'/auth/retorno?code='.urlencode($code));
    }

    /** Só e-mail da lista, conta ativa já existente, com senha definida no servidor e conferida. */
    private function checkTestLogin(string $email, string $password): ?User
    {
        if ($password === '' || ! in_array($email, self::testEmails(), true)) {
            return null;
        }
        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();
        if (! $user || ! $user->password || $user->status !== 'active' || ! Hash::check($password, $user->password)) {
            return null;
        }

        return $user;
    }

    /** Mesma lista fechada do login Google. */
    private function app(Request $request): string
    {
        $app = (string) $request->input('app', $request->query('app'));

        return array_key_exists($app, GoogleAuthController::FRONTS) ? $app : 'onibus';
    }
}
