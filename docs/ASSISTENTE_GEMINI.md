# Assistente Gemini da redação

Ajuda repórteres e editores do Notícias da Quebrada a **apurar e escrever**. Fica no editor de matérias (Painel → Notícias: redação) e nas pautas dos leitores ("Apurar e escrever"). Quem decide e publica é sempre o jornalista.

## O que faz

| Ação | Busca na web | Resultado |
|---|---|---|
| **Pesquisar** | Sim (busca do Google) | Briefing em seções (resumo, o que se sabe com fonte, números, o que apurar, quem ouvir, ângulos para a quebrada), lista de fontes e as sugestões de pesquisa do Google |
| **Rascunho** | Não (usa a pesquisa feita) | Título, linha fina, texto em Markdown e tags no editor; dúvidas marcadas com `[VERIFICAR: …]` |
| **Títulos** | Não | 5 títulos e 3 linhas finas para escolher |
| **Revisar** | Não | Texto revisado (ortografia, clareza) sem mudar fatos + notas do que conferir |
| **Checar fatos** | Sim | Cada afirmação do texto com ✅ ⚠️ ❌ ❓ e a fonte |

Regras fixas enviadas ao modelo: não inventar fatos, números, nomes ou falas; ligar cada informação a uma fonte; marcar dúvidas; proteger crianças, adolescentes e vítimas; o texto passa por revisão humana. Matérias em que o assistente foi usado recebem a marcação **"feita com auxílio de IA"**, exibida no fim da matéria. Só o editor pode retirá-la.

## Como o jornalista conecta

Duas formas, escolhidas no próprio painel:

1. **Conta Google (OAuth)** — botão "Conectar com minha conta Google". O Google pede autorização e o sistema confere se a conta autorizada é **a mesma do login no painel** (mesmo e-mail verificado); se for outra, recusa. O acesso fica guardado criptografado e é renovado sozinho; "Desconectar" revoga no Google.
2. **Chave de API própria** — o jornalista cria uma chave em aistudio.google.com e cola no painel. O sistema testa a chave antes de salvar.

### Quem paga e quem conta o uso

- **Conta Google (OAuth):** a autorização é do jornalista, mas o consumo e a cobrança da Gemini API ficam no **projeto do Google Cloud da plataforma** (o dono do cliente OAuth, ou o projeto em `GEMINI_QUOTA_PROJECT`). Assinaturas pessoais do app Gemini (Google One/AI Pro) **não** valem para a API.
- **Chave própria:** o consumo e a cobrança ficam no projeto do próprio jornalista no AI Studio.

Limites da plataforma: `GEMINI_DAILY_LIMIT_PER_USER` (padrão 80 pedidos/dia por jornalista) e 10 pedidos por minuto. Cada pedido fica registrado (`ai_requests`: ação, modelo, tokens, erro), sem guardar o texto.

## Configuração no Google Cloud (administração)

1. No projeto do Google Cloud do login (o mesmo de `GOOGLE_CLIENT_ID`), ative a **Generative Language API**.
2. Em **Google Auth Platform → Clientes**, no cliente Web já usado pelo login, acrescente o URI de redirecionamento:
   `https://api.daquebrada.app.br/api/v1/ai/google/callback`
3. Em **Acesso a dados (escopos)**, adicione os escopos de `GEMINI_OAUTH_SCOPES` (padrão: `generative-language.retriever` e `cloud-platform`, os usados no guia oficial de OAuth da Gemini API).
4. **Público:** escopos como `cloud-platform` são sensíveis. Para uso fora de uma organização Google Workspace, o app precisa passar pela verificação do Google; até lá, cadastre os jornalistas como **usuários de teste**. Se a redação usar Google Workspace, o tipo **Interno** dispensa a verificação.
5. Ative o faturamento do projeto (a busca do Google na Gemini API é cobrada conforme a tabela de preços).
6. Variáveis (`backend/.env`): `GEMINI_MODEL` (padrão `gemini-3.7-flash`), `GEMINI_OAUTH_SCOPES`, `GEMINI_QUOTA_PROJECT` (opcional), `GEMINI_DAILY_LIMIT_PER_USER`, `GEMINI_MODES` (`google_oauth,api_key`; tire um deles para desativar).

Se o Google responder "escopo insuficiente" ao gerar, confira o passo 3; se responder 403 "API não ativada", o passo 1.

## Privacidade

- Do "Envie sua pauta", só o título, o relato e o local vão para o Gemini — **nunca** nome ou e-mail do leitor.
- O texto enviado é processado pelo Google conforme os termos da Gemini API. Não cole dados pessoais sensíveis nos pedidos.
- As sugestões de pesquisa do Google aparecem junto da pesquisa, como exigem os termos da busca do Google na Gemini API, isoladas e sem scripts.
