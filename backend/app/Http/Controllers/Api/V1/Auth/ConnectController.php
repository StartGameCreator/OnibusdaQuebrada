<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domains\Identity\Models\ConnectLink;
use App\Domains\Identity\Services\ConnectService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** "Entrar com Daquebrada" em sistemas externos (ADR-090). */
class ConnectController extends Controller
{
    public function __construct(private readonly ConnectService $connect) {}

    /** GET /api/v1/auth/connect/{client} — nome do sistema e se a pessoa já autorizou */
    public function show(Request $request, string $client): JsonResponse
    {
        $config = $this->connect->client($client);
        abort_unless($config, 404);

        return response()->json([
            'client' => $client,
            'name' => $config['name'],
            'consented' => (bool) $this->connect->link($request->user(), $client)?->isActive(),
        ]);
    }

    /** POST /api/v1/auth/connect/{client}/authorize {state, code_challenge, consent} */
    public function authorizeClient(Request $request, string $client): JsonResponse
    {
        abort_unless($this->connect->client($client), 404);
        $data = $request->validate([
            'state' => ['required', 'string', 'min:16', 'max:255'],
            'code_challenge' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{43}$/'],
            'consent' => ['sometimes', 'boolean'],
        ]);

        $user = $request->user();
        if (! $this->connect->eligible($user)) {
            return response()->json(['error' => 'account_not_eligible', 'message' => 'Sua conta precisa estar ativa e com o e-mail confirmado. Entre de novo com o Google.'], 403);
        }
        if (! $this->connect->link($user, $client)?->isActive()) {
            if (! ($data['consent'] ?? false)) {
                return response()->json(['error' => 'consent_required', 'message' => 'Confirme o envio dos seus dados para continuar.'], 409);
            }
            $this->connect->consent($user, $client);
        }

        return response()->json(['url' => $this->connect->redirectUrl($user, $client, $data['state'], $data['code_challenge'])]);
    }

    /** POST /api/v1/auth/connect/{client}/token {client_secret, code, code_verifier} — só de servidor para servidor */
    public function token(Request $request, string $client): JsonResponse
    {
        $config = $this->connect->client($client);
        abort_unless($config, 404);
        $data = $request->validate([
            'client_secret' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'size:48'],
            'code_verifier' => ['required', 'string', 'min:43', 'max:128'],
        ]);
        if (! hash_equals($config['secret'], $data['client_secret'])) {
            return response()->json(['error' => 'invalid_client', 'message' => 'Sistema não reconhecido.'], 401);
        }

        $identity = $this->connect->redeem($client, $data['code'], $data['code_verifier']);
        if (! $identity) {
            return response()->json(['error' => 'invalid_code', 'message' => 'Código expirado ou inválido. Entre novamente.'], 422);
        }

        return response()->json($identity)->header('Cache-Control', 'no-store');
    }

    /** GET /api/v1/me/connections */
    public function index(Request $request): JsonResponse
    {
        $links = ConnectLink::where('user_id', $request->user()->id)->whereNotNull('consented_at')->whereNull('revoked_at')->get();

        return response()->json(['data' => $links->map(fn (ConnectLink $l) => [
            'client' => $l->client,
            'name' => config('connect.clients')[$l->client]['name'] ?? $l->client,
            'consented_at' => $l->consented_at->toIso8601String(),
            'last_used_at' => $l->last_used_at?->toIso8601String(),
        ])]);
    }

    /** DELETE /api/v1/me/connections/{client} — a próxima entrada volta a pedir autorização */
    public function destroy(Request $request, string $client): Response
    {
        abort_unless($this->connect->revoke($request->user(), $client), 404);

        return response()->noContent();
    }
}
