<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Services\GoogleLoginService;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Entrada por e-mail SÓ para desenvolvimento local, enquanto o login Google não está configurado.
 * Liga sozinha quando APP_ENV=local, GOOGLE_CLIENT_ID está vazio e o acesso vem da própria máquina;
 * em qualquer outro caso as rotas respondem 404. Ao preencher GOOGLE_CLIENT_ID, o modo some.
 * Não há senha: qualquer e-mail entra (e a conta é criada como passageiro, igual ao Google).
 */
class DevEmailLoginController extends Controller
{
    public function __construct(private readonly GoogleLoginService $login) {}

    public static function enabled(Request $request): bool
    {
        return app()->environment('local')
            && ! config('services.google.client_id')
            && in_array($request->ip(), ['127.0.0.1', '::1'], true);
    }

    /** GET /api/v1/auth/dev-email?app=... — formulário simples (o "Entrar com Google" dos sites cai aqui). */
    public function show(Request $request): Response
    {
        abort_unless(self::enabled($request), 404);
        $app = $this->app($request);
        $action = e(route('api.v1.auth.dev-email.store'));
        $erro = $request->query('erro') ? '<p class="err">Informe um e-mail válido.</p>' : '';

        $html = <<<HTML
<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex"><title>Entrar com e-mail (desenvolvimento)</title>
<style>body{font-family:system-ui,sans-serif;background:#111;color:#eee;display:grid;place-items:center;min-height:100vh;margin:0}
form{background:#1d1d1d;padding:24px;border-radius:16px;width:min(22rem,90vw)}h1{font-size:1.2rem;margin:0 0 4px}
.tag{display:inline-block;background:#f5b400;color:#111;font-weight:700;font-size:.7rem;padding:2px 8px;border-radius:99px}
p{font-size:.85rem;color:#bbb}input,button{width:100%;box-sizing:border-box;padding:12px;border-radius:10px;font-size:1rem;margin-top:8px}
input{border:1px solid #444;background:#111;color:#eee}button{border:0;background:#f5b400;color:#111;font-weight:700;cursor:pointer}.err{color:#ff8a80}</style></head>
<body><form method="post" action="{$action}">
<span class="tag">MODO DESENVOLVIMENTO</span>
<h1>Entrar com e-mail</h1>
<p>O login Google ainda não está configurado nesta máquina. Esta tela só existe no ambiente local e some quando o GOOGLE_CLIENT_ID for preenchido.</p>
{$erro}
<input type="hidden" name="app" value="{$app}">
<input type="email" name="email" required autofocus placeholder="seu@email.com" autocomplete="email">
<button type="submit">Entrar</button>
</form></body></html>
HTML;

        return response($html, 200, ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store']);
    }

    /** POST /api/v1/auth/dev-email {email, app} — mesmo fim do Google: código de uso único em /auth/retorno. */
    public function store(Request $request): RedirectResponse
    {
        abort_unless(self::enabled($request), 404);
        $app = $this->app($request);

        $email = (string) $request->input('email');
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 191) {
            return redirect()->route('api.v1.auth.dev-email.show', ['app' => $app, 'erro' => 1]);
        }

        $user = $this->login->resolveDevEmailUser($email);
        app(AuditLogger::class)->log('identity.dev_email_login', $user, ['app' => $app]);
        $code = $this->login->issueExchangeCode($user);

        return redirect()->away(GoogleAuthController::front($app).'/auth/retorno?code='.urlencode($code));
    }

    /** Mesma lista fechada do login Google. */
    private function app(Request $request): string
    {
        $app = (string) $request->input('app', $request->query('app'));

        return array_key_exists($app, GoogleAuthController::FRONTS) ? $app : 'onibus';
    }
}
