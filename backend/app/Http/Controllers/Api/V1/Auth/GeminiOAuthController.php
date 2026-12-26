<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\AI\Models\AiCredential;
use App\Domains\Identity\Models\User;
use App\Domains\Mecanica\Services\GoogleAgenda;
use App\Domains\Meetings\Models\GoogleAccount;
use App\Http\Controllers\Controller;
use App\Integrations\Gemini\GeminiException;
use App\Integrations\Gemini\GoogleOAuth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * GET /api/v1/ai/google/callback — retorno do Google ao conectar o Gemini (assistente) ou a
 * Agenda/Meet (reuniões). O "state" guarda o usuário e a finalidade.
 * Segue a lógica do login do jornalista: a conta Google autorizada precisa ser a MESMA
 * do usuário logado no painel (e-mail verificado igual). O "state" é de uso único (10 min).
 */
class GeminiOAuthController extends Controller
{
    public function __invoke(Request $request, GoogleOAuth $oauth, AuditLogger $audit): RedirectResponse
    {
        $st = Cache::pull('ai_oauth:'.(string) $request->query('state'));
        // Oficinas do Mecânicos (ADR-102): conexão por oficina, concluída no painel dela
        if (is_array($st) && str_starts_with((string) ($st['purpose'] ?? ''), 'me_')) {
            return redirect()->away(app(GoogleAgenda::class)->receive($st, $request->string('code')->toString() ?: null, $request->filled('error')))->header('Referrer-Policy', 'no-referrer');
        }
        $purpose = is_array($st) ? ($st['purpose'] ?? 'gemini') : 'gemini';
        $userId = is_array($st) ? ($st['user'] ?? null) : $st;
        $back = rtrim((string) config('onibus.frontend_url'), '/').($purpose === 'meet' ? '/admin/reunioes?google=' : '/admin/noticias?gemini=');
        if (! $userId || ! ($user = User::find($userId))) {
            return redirect()->away($back.'expirado');
        }
        if ($request->filled('error') || ! $request->filled('code')) {
            return redirect()->away($back.'cancelado');
        }

        try {
            $tok = $oauth->exchange((string) $request->query('code'));
        } catch (GeminiException) {
            return redirect()->away($back.'erro');
        }
        if (! $tok['email'] || strcasecmp($tok['email'], (string) $user->email) !== 0) {
            return redirect()->away($back.'conta_diferente');
        }
        if (! $tok['refresh_token']) {
            return redirect()->away($back.'sem_permissao_offline');
        }
        $wanted = $purpose === 'meet' ? config('services.google_meet.scopes') : config('services.gemini.oauth_scopes');
        if (array_diff($wanted, explode(' ', $tok['scope']))) {
            return redirect()->away($back.'escopo_negado');
        }

        if ($purpose === 'meet') {
            if ($old = GoogleAccount::where('user_id', $user->id)->first()) {
                $oauth->revoke($old);
                $old->delete();
            }
            GoogleAccount::create([
                'user_id' => $user->id, 'email' => $tok['email'], 'refresh_token' => $tok['refresh_token'],
                'access_token' => $tok['access_token'], 'access_expires_at' => now()->addSeconds($tok['expires_in']), 'scopes' => $tok['scope'],
            ]);
            $audit->log('google.account.connected', null, ['purpose' => 'meet'], $user->id);

            return redirect()->away($back.'conectado');
        }

        if ($old = AiCredential::where('user_id', $user->id)->first()) {
            if ($old->mode === 'google_oauth') {
                $oauth->revoke($old);
            }
            $old->delete();
        }
        AiCredential::create([
            'user_id' => $user->id,
            'mode' => 'google_oauth',
            'google_email' => $tok['email'],
            'refresh_token' => $tok['refresh_token'],
            'access_token' => $tok['access_token'],
            'access_expires_at' => now()->addSeconds($tok['expires_in']),
            'scopes' => $tok['scope'],
        ]);
        $audit->log('ai.credential.connected', null, ['mode' => 'google_oauth'], $user->id);

        return redirect()->away($back.'conectado');
    }
}
