<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Services\PasswordLinkService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;

/** Tela do link de uso único para cadastrar a senha (gerado por `php artisan auth:password-link`). */
class PasswordLinkController extends Controller
{
    public function __construct(private readonly PasswordLinkService $links) {}

    /** GET /api/v1/auth/password/{user}/{token} — só mostra o formulário; não gasta o link. */
    public function show(int $user, string $token): Response
    {
        $account = User::find($user);

        return $account && $this->links->valid($account, $token) ? $this->form($account, $token) : $this->expired();
    }

    /** POST /api/v1/auth/password/{user}/{token} {password, password_confirmation} */
    public function store(Request $request, int $user, string $token): Response
    {
        $account = User::find($user);
        if (! $account || ! $this->links->valid($account, $token)) {
            return $this->expired();
        }

        $check = Validator::make($request->only('password', 'password_confirmation'), [
            'password' => ['required', 'string', 'min:10', 'max:72', 'confirmed'],
        ], [
            'password.confirmed' => 'As duas senhas não são iguais.',
            'password.*' => 'A senha precisa ter de 10 a 72 caracteres.',
        ]);
        if ($check->fails()) {
            return $this->form($account, $token, $check->errors()->first());
        }
        if (! $this->links->setPassword($account, $token, (string) $request->input('password'))) {
            return $this->expired();
        }

        $login = e(route('api.v1.auth.dev-email.show', ['app' => 'onibus']));

        return DevEmailLoginController::page('Senha cadastrada', <<<HTML
<main><h1>Senha cadastrada</h1>
<p>Este link não funciona mais. Entre com o seu e-mail e a senha nova.</p>
<a class="btn" href="{$login}">Entrar</a></main>
HTML);
    }

    private function form(User $account, string $token, ?string $error = null): Response
    {
        $action = e(route('api.v1.auth.password-link.store', ['user' => $account->id, 'token' => $token]));
        $email = e($account->email);
        $erro = $error ? '<p class="err" role="alert">'.e($error).'</p>' : '';

        return DevEmailLoginController::page('Cadastrar senha', <<<HTML
<form method="post" action="{$action}">
<h1>Cadastrar senha</h1>
<p>Conta: <strong>{$email}</strong><br>Use pelo menos 10 caracteres.</p>
{$erro}
<input type="email" name="email" value="{$email}" autocomplete="username" readonly hidden>
<input type="password" name="password" required autofocus minlength="10" maxlength="72" placeholder="senha nova" aria-label="Senha nova" autocomplete="new-password">
<input type="password" name="password_confirmation" required minlength="10" maxlength="72" placeholder="repita a senha" aria-label="Repita a senha" autocomplete="new-password">
<button type="submit">Salvar senha</button>
</form>
HTML, $error ? 422 : 200);
    }

    private function expired(): Response
    {
        return DevEmailLoginController::page('Link vencido', '<main><h1>Link vencido</h1><p>Este link já foi usado ou passou do prazo. Peça um novo.</p></main>', 404);
    }
}
