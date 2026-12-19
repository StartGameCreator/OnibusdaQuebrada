<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\AI\Models\AiCredential;
use App\Domains\AI\Models\AiRequest;
use App\Domains\AI\Services\NewsroomAssistant;
use App\Domains\News\Models\NewsArticle;
use App\Domains\News\Models\NewsTip;
use App\Domains\News\Services\NewsWorkflow;
use App\Http\Controllers\Controller;
use App\Integrations\Gemini\GeminiException;
use App\Integrations\Gemini\GoogleOAuth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Assistente Gemini da redação: conexão da conta e ações de apuração e escrita. */
class NewsAiController extends Controller
{
    public function __construct(private readonly NewsroomAssistant $ai, private readonly AuditLogger $audit) {}

    private function writer(Request $request): void
    {
        abort_unless(NewsWorkflow::canWrite($request->user()), 403);
    }

    /** O jornalista só usa o assistente na matéria que pode editar. */
    private function articleId(Request $request): ?int
    {
        $id = $request->integer('article_id') ?: null;
        if ($id) {
            $a = NewsArticle::findOrFail($id);
            app(NewsWorkflow::class)->assertCanEdit($request->user(), $a);
        }

        return $id;
    }

    /** GET /api/v1/admin/ai/status */
    public function status(Request $request): JsonResponse
    {
        $this->writer($request);
        $cred = AiCredential::where('user_id', $request->user()->id)->first();
        $limit = (int) config('services.gemini.daily_limit');
        $used = AiRequest::where('user_id', $request->user()->id)->where('created_at', '>=', now()->startOfDay())->where('status', 'ok')->count();

        return response()->json(['data' => [
            'connected' => (bool) $cred,
            'mode' => $cred?->mode,
            'google_email' => $cred?->google_email,
            'last_used_at' => $cred?->last_used_at?->toIso8601ZuluString(),
            'model' => config('services.gemini.model'),
            'modes' => config('services.gemini.modes'),
            'google_available' => (bool) config('services.google.client_id') && in_array('google_oauth', config('services.gemini.modes'), true),
            'used_today' => $used,
            'daily_limit' => $limit,
        ]]);
    }

    /** POST /api/v1/admin/ai/google/connect — devolve o endereço de autorização do Google */
    public function connectGoogle(Request $request): JsonResponse
    {
        $this->writer($request);
        abort_unless(config('services.google.client_id') && in_array('google_oauth', config('services.gemini.modes'), true), 503, 'Conexão pela conta Google indisponível neste ambiente.');
        $state = Str::random(48);
        Cache::put('ai_oauth:'.$state, $request->user()->id, 600);

        return response()->json(['data' => ['url' => app(GoogleOAuth::class)->authUrl($state, $request->user()->email)]]);
    }

    /** PUT /api/v1/admin/ai/api-key — usa a chave de API do próprio jornalista (AI Studio) */
    public function saveApiKey(Request $request): JsonResponse
    {
        $this->writer($request);
        abort_unless(in_array('api_key', config('services.gemini.modes'), true), 403, 'Uso de chave própria desativado pela administração.');
        $key = $request->validate(['api_key' => ['required', 'string', 'min:20', 'max:200', 'regex:/^[A-Za-z0-9_\-]+$/']])['api_key'];

        // Confere a chave consultando o modelo configurado
        $check = Http::acceptJson()->timeout(15)->withHeaders(['x-goog-api-key' => $key])
            ->get('https://generativelanguage.googleapis.com/v1beta/models/'.rawurlencode((string) config('services.gemini.model')));
        if ($check->failed()) {
            throw new GeminiException('O Google não aceitou esta chave para o modelo '.config('services.gemini.model').'. Confira a chave no Google AI Studio.', 422, 'invalid_api_key');
        }
        $this->replace($request, ['mode' => 'api_key', 'api_key' => $key]);

        return $this->status($request);
    }

    /** DELETE /api/v1/admin/ai/credentials — desconecta (e revoga o acesso no Google) */
    public function disconnect(Request $request): Response
    {
        $this->writer($request);
        if ($cred = AiCredential::where('user_id', $request->user()->id)->first()) {
            if ($cred->mode === 'google_oauth') {
                app(GoogleOAuth::class)->revoke($cred);
            }
            $cred->delete();
            $this->audit->log('ai.credential.disconnected', null, ['mode' => $cred->mode]);
        }

        return response()->noContent();
    }

    private function replace(Request $request, array $data): void
    {
        if ($old = AiCredential::where('user_id', $request->user()->id)->first()) {
            if ($old->mode === 'google_oauth') {
                app(GoogleOAuth::class)->revoke($old);
            }
            $old->delete();
        }
        AiCredential::create([...$data, 'user_id' => $request->user()->id]);
        $this->audit->log('ai.credential.connected', null, ['mode' => $data['mode']]);
    }

    // ── Ações da redação ────────────────────────────────────────────────────

    /** POST /api/v1/admin/ai/research {topic, context?, article_id?, tip_id?} */
    public function research(Request $request): JsonResponse
    {
        $this->writer($request);
        $d = $request->validate(['topic' => ['required', 'string', 'min:5', 'max:300'], 'context' => ['nullable', 'string', 'max:12000'], 'tip_id' => ['nullable', 'integer']]);
        $context = $d['context'] ?? null;
        if (! empty($d['tip_id']) && ($tip = NewsTip::find($d['tip_id']))) {
            // Só o relato e o local: nome e e-mail do leitor nunca vão para o Gemini
            $context = trim($tip->title."\n".$tip->body.($tip->location ? "\nLocal: ".$tip->location : '')."\n\n".($context ?? ''));
        }

        return response()->json(['data' => $this->ai->research($request->user(), $d['topic'], $context, $this->articleId($request))]);
    }

    /** POST /api/v1/admin/ai/draft {topic, briefing?, sources?, category?, size?, article_id?} */
    public function draft(Request $request): JsonResponse
    {
        $this->writer($request);
        $d = $request->validate([
            'topic' => ['required', 'string', 'min:5', 'max:300'],
            'briefing' => ['nullable', 'string', 'max:20000'],
            'sources' => ['nullable', 'array', 'max:20'],
            'sources.*.title' => ['nullable', 'string', 'max:200'],
            'sources.*.uri' => ['required_with:sources', 'url', 'starts_with:https://'],
            'category' => ['nullable', 'string', 'max:60'],
            'size' => ['nullable', Rule::in(['curta', 'media', 'longa'])],
        ]);

        return response()->json(['data' => $this->ai->draft($request->user(), $d['topic'], $d['briefing'] ?? null, $d['sources'] ?? [], $d['category'] ?? null, $d['size'] ?? 'media', $this->articleId($request))]);
    }

    /** POST /api/v1/admin/ai/headlines {title, body, article_id?} */
    public function headlines(Request $request): JsonResponse
    {
        $this->writer($request);
        $d = $request->validate(['title' => ['nullable', 'string', 'max:160'], 'body' => ['required', 'string', 'min:50', 'max:60000']]);

        return response()->json(['data' => $this->ai->headlines($request->user(), (string) ($d['title'] ?? ''), $d['body'], $this->articleId($request))]);
    }

    /** POST /api/v1/admin/ai/review {body, article_id?} */
    public function review(Request $request): JsonResponse
    {
        $this->writer($request);
        $d = $request->validate(['body' => ['required', 'string', 'min:50', 'max:60000']]);

        return response()->json(['data' => $this->ai->review($request->user(), $d['body'], $this->articleId($request))]);
    }

    /** POST /api/v1/admin/ai/factcheck {body, article_id?} */
    public function factcheck(Request $request): JsonResponse
    {
        $this->writer($request);
        $d = $request->validate(['body' => ['required', 'string', 'min:50', 'max:60000']]);

        return response()->json(['data' => $this->ai->factcheck($request->user(), $d['body'], $this->articleId($request))]);
    }
}
