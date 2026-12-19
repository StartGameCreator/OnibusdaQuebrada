# Reuniões da redação (Google Meet)

Painel → **Reuniões (Google Meet)**. Para repórteres e editores do Notícias da Quebrada.

## Como funciona

- **Agendar** ou **Reunião agora**: título, pauta, horário, duração e convidados (só pessoas da redação).
- O sistema cria o evento no **Google Agenda de quem organiza**, já com o **link do Google Meet**, e o Google envia o convite à agenda de cada convidado (pelo e-mail da conta). Editar ou cancelar avisa todo mundo pelo Google Agenda.
- **Entrar**: o Meet abre numa **janela ao lado do painel** (o Google não permite o Meet dentro de outro site). A pauta, a **ata** e as **tarefas** continuam abertas no painel durante a reunião.
- **Aviso no painel**: 15 minutos antes e durante a reunião, aparece uma faixa no topo de qualquer página do painel com o botão "Entrar".
- **Ata**: salva sozinha a cada pausa na digitação. Se outra pessoa salvou antes, o painel avisa para juntar as versões (nada é sobrescrito sem querer).
- **Resumir com Gemini**: usa o assistente da pessoa (ver `docs/ASSISTENTE_GEMINI.md`) para gerar resumo, decisões e tarefas sugeridas a partir da ata. As tarefas só entram na lista se alguém clicar em "Adicionar".
- **Respostas**: cada convidado marca Vai / Talvez / Não vai. O painel mostra quem entrou pelo botão "Entrar" (✓).

Para **criar** reuniões é preciso conectar o Google Agenda (botão na página de Reuniões), com a **mesma conta Google do login no painel**. Para **participar**, não precisa conectar nada.

## Configuração no Google Cloud (administração)

No mesmo projeto e cliente OAuth do login:

1. Ative a **Google Calendar API**.
2. Em **Acesso a dados (escopos)**, adicione `https://www.googleapis.com/auth/calendar.events` (escopo sensível: mesma regra de verificação/usuários de teste do assistente Gemini).
3. O URI de retorno é o mesmo do assistente: `https://api.daquebrada.app.br/api/v1/ai/google/callback`.
4. As contas dos jornalistas precisam ter o Google Meet ativado (contas Google pessoais têm; em Google Workspace, depende do administrador).

Variáveis: `GOOGLE_MEET_SCOPES` (padrão `calendar.events`) e `GOOGLE_MEET_TIMEZONE` (padrão `America/Sao_Paulo`).

## Limites e privacidade

- O e-mail da conta de cada convidado aparece no convite do Google Agenda para os demais participantes.
- O conteúdo da reunião (áudio e vídeo) fica com o Google Meet; o painel guarda pauta, ata, tarefas, respostas e quem clicou em "Entrar".
- Gravação e transcrição do Meet não estão integradas (dependem do plano Google Workspace e de escopos extras).
