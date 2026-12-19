<?php

namespace App\Integrations\Gemini;

use App\Domains\AI\Models\AiCredential;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Cliente da Gemini API (generativelanguage.googleapis.com, v1beta, models/{model}:generateContent).
 * Autentica com o access token OAuth do jornalista (Authorization: Bearer) ou com a chave de API
 * dele (x-goog-api-key). Busca na web pelo tool "google_search".
 */
class GeminiClient
{
    public function __construct(private readonly GoogleOAuth $oauth) {}

    /**
     * @param  array{system?: string, prompt: string, search?: bool, json_schema?: array}  $req
     * @return array{text: string, json: ?array, sources: list<array{title: string, uri: string}>, queries: list<string>, search_widget: ?string, usage: array{prompt: int, output: int}, model: string}
     */
    public function generate(AiCredential $cred, array $req): array
    {
        $model = (string) config('services.gemini.model');
        $body = [
            'contents' => [['role' => 'user', 'parts' => [['text' => $req['prompt']]]]],
        ];
        if (! empty($req['system'])) {
            $body['systemInstruction'] = ['parts' => [['text' => $req['system']]]];
        }
        if (! empty($req['search'])) {
            $body['tools'] = [['google_search' => (object) []]];
        }
        if (! empty($req['json_schema'])) {
            $body['generationConfig'] = ['responseMimeType' => 'application/json', 'responseSchema' => $req['json_schema']];
        }

        $http = Http::acceptJson()->timeout(90)->connectTimeout(10);
        if ($cred->mode === 'api_key') {
            $http = $http->withHeaders(['x-goog-api-key' => (string) $cred->api_key]);
        } else {
            $http = $http->withToken($this->oauth->accessToken($cred));
            if ($project = config('services.gemini.quota_project')) {
                $http = $http->withHeaders(['x-goog-user-project' => $project]);
            }
        }

        try {
            $res = $http->post('https://generativelanguage.googleapis.com/v1beta/models/'.rawurlencode($model).':generateContent', $body);
        } catch (Throwable $e) {
            report($e);
            throw new GeminiException('Não foi possível falar com o Gemini agora. Tente de novo em instantes.', 502, 'gemini_unreachable');
        }

        if ($res->status() === 401 || $res->status() === 403) {
            $msg = (string) $res->json('error.message', '');
            throw new GeminiException($cred->mode === 'api_key'
                ? 'O Google recusou sua chave de API do Gemini. Confira a chave no AI Studio.'
                : 'O Google recusou o acesso da sua conta ao Gemini. Conecte de novo; se continuar, a administração precisa ativar a Generative Language API no projeto do Google Cloud.'.($msg ? ' ('.mb_substr($msg, 0, 160).')' : ''), 403, 'gemini_forbidden');
        }
        if ($res->status() === 429) {
            throw new GeminiException('Limite de uso do Gemini atingido. Tente mais tarde.', 429, 'gemini_quota');
        }
        if ($res->failed()) {
            throw new GeminiException('O Gemini devolveu um erro: '.mb_substr((string) $res->json('error.message', 'desconhecido'), 0, 200), 502);
        }

        $cand = $res->json('candidates.0') ?? [];
        if (($cand['finishReason'] ?? null) === 'SAFETY' || empty($cand['content']['parts'])) {
            throw new GeminiException('O Gemini não gerou resposta para este pedido (filtro de segurança ou conteúdo vazio). Reformule o pedido.', 422, 'gemini_blocked');
        }
        $text = trim(implode('', array_map(fn ($p) => $p['text'] ?? '', $cand['content']['parts'])));
        $meta = $cand['groundingMetadata'] ?? [];

        $sources = [];
        foreach ($meta['groundingChunks'] ?? [] as $chunk) {
            $uri = (string) ($chunk['web']['uri'] ?? '');
            if (str_starts_with($uri, 'https://')) {
                $sources[] = ['title' => mb_substr((string) ($chunk['web']['title'] ?? $uri), 0, 200), 'uri' => $uri];
            }
        }
        $json = null;
        if (! empty($req['json_schema'])) {
            $json = json_decode(preg_replace('/^```(?:json)?\s*|\s*```$/', '', $text), true);
            if (! is_array($json)) {
                throw new GeminiException('O Gemini devolveu um formato inesperado. Tente de novo.', 502, 'gemini_bad_json');
            }
        }

        return [
            'text' => $text,
            'json' => $json,
            'sources' => $sources,
            'queries' => array_values(array_map('strval', $meta['webSearchQueries'] ?? [])),
            // Exigência dos termos da busca do Google: exibir as sugestões de pesquisa junto do resultado
            'search_widget' => $meta['searchEntryPoint']['renderedContent'] ?? null,
            'usage' => [
                'prompt' => (int) $res->json('usageMetadata.promptTokenCount', 0),
                'output' => (int) $res->json('usageMetadata.candidatesTokenCount', 0),
            ],
            'model' => $model,
        ];
    }
}
