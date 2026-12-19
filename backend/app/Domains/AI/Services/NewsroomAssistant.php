<?php

namespace App\Domains\AI\Services;

use App\Domains\AI\Models\AiCredential;
use App\Domains\AI\Models\AiRequest;
use App\Domains\Identity\Models\User;
use App\Domains\News\Models\NewsArticle;
use App\Integrations\Gemini\GeminiClient;
use App\Integrations\Gemini\GeminiException;
use Throwable;

/**
 * Assistente de redação com Gemini. Ele ajuda a apurar e escrever; quem publica é o jornalista.
 * Regras fixas no prompt: não inventar fatos, falas, números ou nomes; citar fontes; marcar
 * dúvidas com [VERIFICAR]; proteger crianças, adolescentes e vítimas.
 */
class NewsroomAssistant
{
    private const SYSTEM = <<<'TXT'
Você é assistente da redação do portal Notícias da Quebrada, jornalismo local do Distrito Federal e Entorno (Brasil).
Escreva sempre em português do Brasil, em linguagem clara, direta e respeitosa com as periferias.
Regras obrigatórias:
1. Nunca invente fatos, números, datas, nomes, cargos ou falas. Use apenas o que estiver nas fontes ou no material fornecido.
2. Toda informação factual deve poder ser ligada a uma fonte. Quando não tiver certeza, escreva [VERIFICAR: o que precisa ser confirmado].
3. Não crie citações entre aspas que não estejam literalmente nas fontes.
4. Não exponha dados pessoais de crianças, adolescentes, vítimas ou suspeitos não condenados; não use termos sensacionalistas.
5. Diferencie fato de opinião. Ouça os dois lados: indique quem a reportagem ainda deve procurar.
6. O texto será revisado por um jornalista humano antes de qualquer publicação.
TXT;

    public function __construct(private readonly GeminiClient $gemini) {}

    public function credential(User $user): AiCredential
    {
        $cred = AiCredential::where('user_id', $user->id)->first();
        if (! $cred) {
            throw new GeminiException('Conecte o Gemini primeiro: use sua conta Google ou sua chave de API.', 409, 'gemini_not_connected');
        }

        return $cred;
    }

    private function run(User $user, string $action, array $req, ?int $articleId = null): array
    {
        $limit = (int) config('services.gemini.daily_limit');
        $used = AiRequest::where('user_id', $user->id)->where('created_at', '>=', now()->startOfDay())->where('status', 'ok')->count();
        if ($used >= $limit) {
            throw new GeminiException("Você atingiu o limite de {$limit} pedidos ao assistente hoje.", 429, 'daily_limit');
        }
        $cred = $this->credential($user);
        $log = ['user_id' => $user->id, 'news_article_id' => $articleId, 'action' => $action, 'model' => (string) config('services.gemini.model'), 'mode' => $cred->mode, 'grounded' => ! empty($req['search'])];
        try {
            $out = $this->gemini->generate($cred, ['system' => self::SYSTEM, ...$req]);
        } catch (Throwable $e) {
            AiRequest::create([...$log, 'status' => 'error', 'error' => mb_substr($e->getMessage(), 0, 300)]);
            throw $e;
        }
        AiRequest::create([...$log, 'prompt_tokens' => $out['usage']['prompt'], 'output_tokens' => $out['usage']['output']]);
        $cred->forceFill(['last_used_at' => now()])->save();
        if ($articleId) {
            NewsArticle::whereKey($articleId)->update(['ai_assisted' => true]);
        }

        return $out + ['remaining_today' => max(0, $limit - $used - 1)];
    }

    /** Apuração com busca do Google: resumo, fatos com fonte, pontos a apurar e quem ouvir. */
    public function research(User $user, string $topic, ?string $context = null, ?int $articleId = null): array
    {
        $prompt = "Pesquise na web e prepare um briefing de apuração para uma matéria sobre:\n\"{$topic}\"\n"
            .($context ? "\nMaterial já disponível (pauta ou rascunho):\n\"\"\"\n".mb_substr($context, 0, 8000)."\n\"\"\"\n" : '')
            ."\nPriorize fontes oficiais (governo do DF, prefeituras do Entorno, órgãos públicos), veículos de imprensa reconhecidos e dados públicos. "
            ."Responda em Markdown com estas seções:\n## Resumo\n## O que já se sabe (cada item com a fonte)\n## Dados e números (com fonte e data)\n## O que ainda precisa ser apurado\n## Quem ouvir\n## Ângulos para a quebrada\n"
            .'Se encontrar informações conflitantes, mostre as versões e as fontes de cada uma.';

        $out = $this->run($user, 'research', ['prompt' => $prompt, 'search' => true], $articleId);

        return ['briefing' => $out['text'], 'sources' => $out['sources'], 'queries' => $out['queries'], 'search_widget' => $out['search_widget'], 'remaining_today' => $out['remaining_today']];
    }

    /** Rascunho estruturado a partir da pauta e do briefing (sem busca nova: usa só o material dado). */
    public function draft(User $user, string $topic, ?string $briefing, array $sources = [], ?string $category = null, string $size = 'media', ?int $articleId = null): array
    {
        $words = ['curta' => '250 a 350', 'media' => '450 a 650', 'longa' => '800 a 1100'][$size] ?? '450 a 650';
        $src = collect($sources)->take(15)->map(fn ($s, $i) => '['.($i + 1).'] '.($s['title'] ?? '').' — '.($s['uri'] ?? ''))->implode("\n");
        $prompt = "Escreva o rascunho de uma matéria jornalística ({$words} palavras) sobre:\n\"{$topic}\"\n"
            .($category ? "Editoria: {$category}.\n" : '')
            ."\nUse SOMENTE as informações abaixo.\nBriefing de apuração:\n\"\"\"\n".mb_substr((string) $briefing, 0, 12000)."\n\"\"\"\n"
            .($src ? "Fontes:\n{$src}\n" : '')
            ."\nFormato do corpo: Markdown simples (parágrafos curtos, intertítulos com ##, listas com -). "
            .'Primeiro parágrafo responde o quê, quem, quando, onde e por quê. Cite a fonte no texto (ex.: "segundo a Secretaria de Mobilidade") e inclua links [nome](https://...) só com endereços das fontes listadas. '
            .'Marque com [VERIFICAR: ...] tudo que precise de confirmação. Não crie falas entre aspas. Termine indicando quem a reportagem procurou ou ainda vai procurar, sem inventar respostas.';

        $schema = [
            'type' => 'OBJECT',
            'properties' => [
                'title' => ['type' => 'STRING', 'description' => 'Título com até 100 caracteres, informativo, sem caixa alta e sem clickbait'],
                'subtitle' => ['type' => 'STRING', 'description' => 'Linha fina com até 220 caracteres'],
                'body' => ['type' => 'STRING', 'description' => 'Corpo em Markdown simples'],
                'tags' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING'], 'description' => 'Até 6 tags curtas em minúsculas'],
            ],
            'required' => ['title', 'subtitle', 'body', 'tags'],
        ];
        $out = $this->run($user, 'draft', ['prompt' => $prompt, 'json_schema' => $schema], $articleId);
        $j = $out['json'];

        return [
            'title' => mb_substr(trim((string) ($j['title'] ?? '')), 0, 160),
            'subtitle' => mb_substr(trim((string) ($j['subtitle'] ?? '')), 0, 300),
            'body' => trim(strip_tags((string) ($j['body'] ?? ''))),
            'tags' => array_slice(array_values(array_filter(array_map(fn ($t) => mb_strtolower(trim((string) $t)), (array) ($j['tags'] ?? [])))), 0, 6),
            'remaining_today' => $out['remaining_today'],
        ];
    }

    /** Sugestões de título e linha fina. */
    public function headlines(User $user, string $title, string $body, ?int $articleId = null): array
    {
        $schema = [
            'type' => 'OBJECT',
            'properties' => [
                'titles' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'subtitles' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
            ],
            'required' => ['titles', 'subtitles'],
        ];
        $out = $this->run($user, 'headlines', ['prompt' => "Sugira 5 títulos (até 100 caracteres, informativos, sem clickbait e sem prometer o que o texto não diz) e 3 linhas finas (até 220 caracteres) para a matéria abaixo. Use só o que está no texto.\nTítulo atual: {$title}\nTexto:\n\"\"\"\n".mb_substr($body, 0, 12000)."\n\"\"\"", 'json_schema' => $schema], $articleId);

        return [
            'titles' => array_slice(array_map(fn ($t) => mb_substr(trim((string) $t), 0, 160), (array) ($out['json']['titles'] ?? [])), 0, 5),
            'subtitles' => array_slice(array_map(fn ($t) => mb_substr(trim((string) $t), 0, 300), (array) ($out['json']['subtitles'] ?? [])), 0, 3),
            'remaining_today' => $out['remaining_today'],
        ];
    }

    /** Revisão de texto: ortografia, clareza e padrão do portal, sem mudar fatos. */
    public function review(User $user, string $body, ?int $articleId = null): array
    {
        $schema = [
            'type' => 'OBJECT',
            'properties' => [
                'revised_body' => ['type' => 'STRING', 'description' => 'Texto revisado em Markdown simples'],
                'notes' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING'], 'description' => 'O que foi mudado e por quê, e problemas que o jornalista deve resolver'],
            ],
            'required' => ['revised_body', 'notes'],
        ];
        $out = $this->run($user, 'review', ['prompt' => "Revise o texto abaixo: ortografia, gramática, clareza, frases longas, repetições e padrão jornalístico. NÃO acrescente nem retire informações, números, nomes ou falas; mantenha links e marcações [VERIFICAR]. Aponte nas notas trechos sem fonte, possíveis exposições de dados pessoais e termos sensacionalistas.\n\"\"\"\n".mb_substr($body, 0, 20000)."\n\"\"\"", 'json_schema' => $schema], $articleId);

        return [
            'revised_body' => trim(strip_tags((string) ($out['json']['revised_body'] ?? ''))),
            'notes' => array_slice(array_map('strval', (array) ($out['json']['notes'] ?? [])), 0, 20),
            'remaining_today' => $out['remaining_today'],
        ];
    }

    /** Checagem: lista as afirmações do texto e o que a busca encontrou para cada uma. */
    public function factcheck(User $user, string $body, ?int $articleId = null): array
    {
        $prompt = "Faça uma checagem de fatos do texto abaixo usando busca na web. Liste cada afirmação verificável (números, datas, nomes, cargos, eventos) e classifique como: ✅ confirmada, ⚠️ parcialmente / com ressalvas, ❌ contraditada, ❓ não encontrada. Para cada uma, explique em uma frase e indique a fonte. Responda em Markdown, uma afirmação por item de lista. Não reescreva o texto.\n\"\"\"\n".mb_substr($body, 0, 15000)."\n\"\"\"";
        $out = $this->run($user, 'factcheck', ['prompt' => $prompt, 'search' => true], $articleId);

        return ['report' => $out['text'], 'sources' => $out['sources'], 'queries' => $out['queries'], 'search_widget' => $out['search_widget'], 'remaining_today' => $out['remaining_today']];
    }

    /** Resumo da reunião a partir da pauta e da ata digitada (sem busca na web). */
    public function meetingSummary(User $user, string $title, ?string $agenda, string $notes): array
    {
        $schema = [
            'type' => 'OBJECT',
            'properties' => [
                'summary' => ['type' => 'STRING', 'description' => 'Resumo em até 6 frases'],
                'decisions' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'tasks' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
                    'text' => ['type' => 'STRING'],
                    'owner' => ['type' => 'STRING', 'description' => 'Nome do responsável como aparece na ata, ou vazio'],
                    'due' => ['type' => 'STRING', 'description' => 'Prazo AAAA-MM-DD se citado, ou vazio'],
                ], 'required' => ['text']]],
            ],
            'required' => ['summary', 'decisions', 'tasks'],
        ];
        $prompt = "Resuma a reunião de pauta da redação abaixo. Use só o que está na ata; não invente decisões, nomes ou prazos.\nTítulo: {$title}\n"
            .($agenda ? "Pauta prevista:\n\"\"\"\n".mb_substr($agenda, 0, 4000)."\n\"\"\"\n" : '')
            ."Ata:\n\"\"\"\n".mb_substr($notes, 0, 20000)."\n\"\"\"";
        $out = $this->run($user, 'meeting', ['prompt' => $prompt, 'json_schema' => $schema]);
        $j = $out['json'];

        return [
            'summary' => trim(strip_tags((string) ($j['summary'] ?? ''))),
            'decisions' => array_slice(array_map(fn ($d) => trim(strip_tags((string) $d)), (array) ($j['decisions'] ?? [])), 0, 20),
            'tasks' => array_slice(array_map(fn ($t) => [
                'text' => mb_substr(trim(strip_tags((string) ($t['text'] ?? ''))), 0, 300),
                'owner' => trim((string) ($t['owner'] ?? '')),
                'due' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($t['due'] ?? '')) ? $t['due'] : null,
            ], (array) ($j['tasks'] ?? [])), 0, 20),
            'remaining_today' => $out['remaining_today'],
        ];
    }
}
