<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Services\GoogleLoginService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

class GoogleAuthController extends Controller
{
    /** Lista fechada de destinos do login (app => chave de config). Nada de URL vinda do navegador. */
    public const FRONTS = [
        'onibus' => 'onibus.frontend_url',
        'hub' => 'onibus.hub_frontend_url',
        'radio' => 'onibus.radio_frontend_url',
        'noticias' => 'onibus.news_frontend_url',
        'imoveis' => 'onibus.realestate_frontend_url',
        'gambiras' => 'onibus.gambiras_frontend_url',
        'carangos' => 'onibus.carangos_frontend_url',
        'cultura' => 'onibus.cultura_frontend_url',
        'profissionais' => 'onibus.profissionais_frontend_url',
        'cursos' => 'onibus.cursos_frontend_url',
        'eventos' => 'onibus.eventos_frontend_url',
        'politica' => 'onibus.politica_frontend_url',
        'motorista' => 'onibus.motorista_frontend_url',
        'motorista_app' => 'onibus.motorista_app_return',
        'marceneiro' => 'onibus.marceneiro_frontend_url',
        'barbeiros' => 'onibus.barbeiros_frontend_url',
        'botecos' => 'onibus.botecos_frontend_url',
        'mecanicos' => 'onibus.mecanicos_frontend_url',
        'tv' => 'onibus.tv_frontend_url',
        'delivery' => 'onibus.delivery_frontend_url',
    ];

    public function __construct(private readonly GoogleLoginService $login) {}

    public static function front(string $app): string
    {
        return rtrim((string) config(self::FRONTS[$app] ?? self::FRONTS['onibus']), '/');
    }

    /**
     * POST /api/v1/auth/handoff {app} — login central (ADR-087): quem está conectado no daquebrada.app.br
     * entra em outro site do ecossistema sem passar pelo Google de novo. Gera o mesmo código de uso único
     * do login (curta duração) e devolve a URL /auth/retorno do site escolhido, que já troca o código por token.
     * Com to=painel (só no onibus), a pessoa cai direto no painel de controle.
     */
    public function handoff(Request $request): JsonResponse
    {
        $data = $request->validate([
            'app' => ['required', 'string', Rule::in(array_values(array_diff(array_keys(self::FRONTS), ['hub', 'motorista_app'])))],
            'to' => ['sometimes', 'prohibited_unless:app,onibus', Rule::in(['painel'])],
        ]);
        $code = $this->login->issueExchangeCode($request->user());
        app(AuditLogger::class)->log('identity.handoff', $request->user(), ['app' => $data['app']]);

        return response()->json(['url' => self::front($data['app']).'/auth/retorno?code='.urlencode($code).(isset($data['to']) ? '&ir='.$data['to'] : '')]);
    }

    /** GET /api/v1/auth/google/redirect */
    public function redirect(Request $request): RedirectResponse|JsonResponse
    {
        if (! config('services.google.client_id')) {
            // Máquina de desenvolvimento, ou acesso de teste com senha (TEST_LOGIN_EMAILS), até o Google ser configurado
            if (DevEmailLoginController::enabled($request)) {
                return redirect()->route('api.v1.auth.dev-email.show', ['app' => (string) $request->query('app')]);
            }

            return response()->json([
                'error' => 'google_not_configured',
                'message' => 'Login Google ainda não configurado neste ambiente (GOOGLE_CLIENT_ID).',
            ], 503);
        }

        // ?app=hub|barbeiros|botecos|mecanicos|tv|delivery|radio|noticias|imoveis|gambiras|carangos|cultura|profissionais|cursos|eventos|politica|motorista|marceneiro volta para o site de origem; motorista_app volta para o app Android/iOS (esquema motoristadaquebrada://). Lista fechada, guardada por 10 min.
        $app = array_key_exists((string) $request->query('app'), self::FRONTS) ? $request->query('app') : 'onibus';

        return Socialite::driver('google')->stateless()->scopes(['openid', 'email', 'profile'])->redirect()
            ->withCookie(cookie('odq_login_app', $app, 10, null, null, $request->isSecure(), true, false, 'lax'));
    }

    /** GET /api/v1/auth/google/callback — redireciona ao PWA com um código de uso único. */
    public function callback(Request $request): RedirectResponse
    {
        $front = self::front((string) $request->cookie('odq_login_app'));

        try {
            $g = Socialite::driver('google')->stateless()->user();
        } catch (Throwable $e) {
            report($e);

            // O app nativo só escuta /auth/retorno; os sites mostram o erro em /entrar
            return redirect()->away($front.($request->cookie('odq_login_app') === 'motorista_app' ? '/auth/retorno?erro=google' : '/entrar?erro=google'));
        }

        $raw = $g->getRaw();
        $user = $this->login->resolveUser([
            'id' => (string) $g->getId(),
            'email' => Str::lower((string) $g->getEmail()),
            'name' => $g->getName(),
            'avatar' => $g->getAvatar(),
            'email_verified' => (bool) ($raw['email_verified'] ?? $raw['verified_email'] ?? false),
        ]);

        $code = $this->login->issueExchangeCode($user);

        return redirect()->away($front.'/auth/retorno?code='.urlencode($code));
    }

    /** POST /api/v1/auth/exchange {code, device_name} */
    public function exchange(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'size:48'],
            'device_name' => ['required', 'string', 'max:100'],
        ]);

        $user = $this->login->consumeExchangeCode($data['code']);
        if (! $user) {
            return response()->json(['error' => 'invalid_code', 'message' => 'Código expirado ou inválido. Entre novamente.'], 422);
        }

        $token = $user->createToken($data['device_name'], ['*'], now()->addDays(60));

        return response()->json([
            'token' => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
        ]);
    }
}
