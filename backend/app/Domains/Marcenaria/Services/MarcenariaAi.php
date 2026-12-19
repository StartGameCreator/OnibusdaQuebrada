<?php

namespace App\Domains\Marcenaria\Services;

use App\Domains\AI\Models\AiCredential;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Engine\NarrativeInterpreter;
use App\Domains\Marcenaria\Engine\Redactor;
use App\Domains\Marcenaria\Models\AiRequestLog;
use App\Domains\Marcenaria\Models\Project;
use App\Integrations\Gemini\GeminiClient;
use App\Integrations\Gemini\GeminiException;
use Throwable;

/**
 * Interpretação da narrativa pelo Gemini, com a conta/chave que a própria pessoa conectou (mesmo fluxo do
 * assistente da redação). A resposta passa por travas no servidor antes de virar requisito:
 *  - só chaves conhecidas; confiança limitada a 0,8; tudo entra "pendente";
 *  - o trecho citado ("evidence") precisa existir no texto;
 *  - toda medida em mm precisa sair de um número escrito no texto (NarrativeInterpreter::numberAppearsIn).
 * O que cair numa trava vai para "discarded", com o motivo — nunca entra silenciosamente.
 */
class MarcenariaAi
{
    private const KEYS = ['furniture_type', 'environment', 'width', 'height', 'depth', 'wall_width', 'ceiling_height', 'doors', 'drawers', 'shelves', 'bays', 'columns',
        'finish', 'material', 'feature', 'handle', 'appliance', 'obstacle', 'usage', 'style', 'budget'];

    private const SYSTEM = <<<'TXT'
Você ajuda marceneiros a transformar a descrição de um cliente em requisitos de projeto de móveis.
Regras obrigatórias:
- Extraia SOMENTE o que está escrito. Nunca invente, estime ou complete medidas, quantidades ou materiais.
- Para cada requisito, copie em "evidence" o trecho exato do texto de onde ele saiu.
- Medidas: só preencha "value_mm" quando o texto tiver número E unidade (mm, cm ou m). Sem unidade, faça uma pergunta.
- Se algo estiver ambíguo, não decida: escreva uma pergunta curta em "questions".
- Responda em português do Brasil.
TXT;

    public function interpret(User $user, Project $p): array
    {
        $cred = AiCredential::where('user_id', $user->id)->first();
        if (! $cred) {
            throw new GeminiException('Conecte o Gemini (conta Google ou chave de API) na área de IA da Daquebrada para usar a interpretação por IA. A interpretação por regras funciona sem isso.', 409, 'gemini_not_connected');
        }
        $limit = (int) config('services.gemini.daily_limit');
        if (AiRequestLog::where('user_id', $user->id)->where('created_at', '>=', now()->startOfDay())->where('status', 'ok')->count() >= $limit) {
            throw new GeminiException("Você atingiu o limite de {$limit} pedidos de IA hoje.", 429, 'daily_limit');
        }
        $schema = [
            'type' => 'OBJECT',
            'properties' => [
                'requirements' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
                    'key' => ['type' => 'STRING', 'enum' => self::KEYS],
                    'value_text' => ['type' => 'STRING'],
                    'value_mm' => ['type' => 'INTEGER', 'nullable' => true],
                    'confidence' => ['type' => 'NUMBER'],
                    'evidence' => ['type' => 'STRING'],
                ], 'required' => ['key', 'value_text', 'confidence', 'evidence']]],
                'questions' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
            ],
            'required' => ['requirements', 'questions'],
        ];
        // LGPD: o provedor de IA recebe o texto sem e-mail, telefone, CPF/CNPJ, CEP e número da casa
        $safe = Redactor::redact(mb_substr((string) $p->narrative, 0, 6000))['text'];
        $log = ['user_id' => $user->id, 'workshop_id' => $p->workshop_id, 'project_id' => $p->id, 'purpose' => 'interpret', 'provider' => 'gemini', 'model' => (string) config('services.gemini.model')];
        try {
            $out = app(GeminiClient::class)->generate($cred, ['system' => self::SYSTEM, 'prompt' => "Descrição do cliente:\n\"\"\"\n".$safe."\n\"\"\"", 'json_schema' => $schema]);
        } catch (Throwable $e) {
            AiRequestLog::create($log + ['status' => 'error', 'error' => mb_substr($e->getMessage(), 0, 300)]);
            throw $e;
        }
        // custo desconhecido aqui (cota da própria conta da pessoa): fica 0 e o consumo é contado em tokens
        AiRequestLog::create($log + ['input_tokens' => $out['usage']['prompt'], 'output_tokens' => $out['usage']['output']]);
        $cred->forceFill(['last_used_at' => now()])->save();

        return self::guard((array) ($out['json'] ?? []), $safe);
    }

    /** Travas anti-invenção (pública e pura para teste). */
    public static function guard(array $json, string $text): array
    {
        $plain = NarrativeInterpreter::fold($text);
        $ok = [];
        $discarded = [];
        foreach (array_slice((array) ($json['requirements'] ?? []), 0, 60) as $r) {
            $key = (string) ($r['key'] ?? '');
            $ev = trim((string) ($r['evidence'] ?? ''));
            $why = null;
            if (! in_array($key, self::KEYS, true)) {
                $why = 'chave desconhecida';
            } elseif ($ev === '' || ! str_contains($plain, NarrativeInterpreter::fold($ev))) {
                $why = 'o trecho citado não existe no texto';
            }
            $isDim = in_array($key, ProjectService::DIMENSION_KEYS, true);
            $mm = isset($r['value_mm']) && is_numeric($r['value_mm']) ? (int) $r['value_mm'] : null;
            if (! $why && $isDim && ($mm === null || $mm <= 0)) {
                $why = 'medida sem número e unidade no texto';
            }
            if (! $why && $mm !== null && ! NarrativeInterpreter::numberAppearsIn($mm, $ev)) {
                $why = "a medida {$mm} mm não aparece no trecho citado";
            }
            if ($why) {
                $discarded[] = ['key' => $key, 'value' => $r['value_text'] ?? null, 'reason' => $why];

                continue;
            }
            $value = $isDim ? $mm : (in_array($key, ['doors', 'drawers', 'shelves', 'bays', 'columns'], true) && is_numeric($r['value_text'] ?? null) ? (int) $r['value_text'] : mb_substr((string) ($r['value_text'] ?? ''), 0, 120));
            $ok[] = ['key' => $key, 'value' => $value, 'unit' => $isDim ? 'mm' : null, 'origin' => 'ai_inferred',
                'confidence' => round(max(0, min(0.8, (float) ($r['confidence'] ?? 0.5))), 3), 'evidence' => mb_substr($ev, 0, 120), 'notes' => 'Sugerido pela IA. Confirme.'];
        }
        $questions = array_values(array_filter(array_map(fn ($q) => mb_substr(trim((string) $q), 0, 200), array_slice((array) ($json['questions'] ?? []), 0, 10))));

        return ['requirements' => $ok, 'questions' => $questions, 'discarded' => $discarded];
    }
}
