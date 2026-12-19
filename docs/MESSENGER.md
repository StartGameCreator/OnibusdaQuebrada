# Messenger da Daquebrada

Mensagens 1:1 no estilo do LinkedIn, para todo o ecossistema: app do Ônibus da Quebrada (passageiro e painel administrativo), site da Rádio e portal de Notícias. **Não aparece na tela de condução do motorista.** É um canal novo, separado das conversas de trabalho (empresa ↔ profissionais e Rede de profissionais).

## Como funciona

- **Ativação**: a pessoa logada declara a faixa de idade (18+, 16–17 ou menos de 16), escolhe nome, título, cidade e recado, e aceita as regras. Menos de 16: não ativa.
- **Conexões**: convite → aceite, como no LinkedIn. Só conexões conversam. Convite recusado só pode ser refeito depois de 30 dias. Limite diário de convites (40 adultos, 10 para 16–17).
- **Conversas**: janela acoplada no canto inferior direito (até 2 abertas no desktop; tela cheia no celular), "digitando…", visto (✓✓), editar em até 15 min, apagar, arquivar, limpar só para mim, silenciar.
- **Perfil e presença (estilo MSN)**: no perfil, a **linha superior** mostra "♫ Ouvindo: Artista — Música" quando a Rádio da Quebrada está tocando para a pessoa; abaixo, "Online no app Ônibus da Quebrada / no site da Rádio / no Notícias / no painel". Cada parte (online, de onde, ouvindo) é uma opção **desligada por padrão** e aparece **só para conexões**. O recado pessoal (status) aparece quando ela não está ouvindo nada.
- **Tempo real**: eventos no canal privado `user.{id}` do Reverb (`messenger.message`, `.message.updated`, `.read`, `.typing`, `.invite`, `.connection`). Sem Reverb configurado, consulta periódica.

## Proteções

| Regra | Como |
|---|---|
| Só conexões conversam | servidor recusa envio sem conexão aceita |
| 16–17 anos | nunca aparece na busca; adultos não podem convidar (resposta genérica, não revela a idade); pode convidar quem conhece; conversas com links, telefones, e-mails e "me chama no zap/insta" bloqueados |
| Bloqueio | reaproveita `user_blocks` (vale no ecossistema), desfaz a conexão, impede convite e mensagem |
| Denúncia | por mensagem ou conversa, com opção de bloquear junto; a moderação vê só as últimas 20 mensagens até o ponto denunciado; "risco a menor" aparece primeiro |
| Suspensão | moderação suspende do Messenger; reativação registrada na auditoria |
| Privacidade | texto das mensagens criptografado no banco (APP_KEY); apagadas somem para os dois e o texto é eliminado em 30 dias (`messenger:purge-deleted`); presença não usa os dados anônimos de audiência da rádio |
| Abuso | 30 mensagens/min, 180 requisições/min por pessoa |

## Telas

- Messenger: componente `MessengerDock` (pasta idêntica em `frontend/src/modules/messenger`, `radio-web/src/messenger`, `news-web/src/messenger`).
- Moderação: **Administração → Messenger: denúncias** (`/admin/messenger`), para moderador e superadmin.

## O que ainda não tem (próximas etapas)

Grupos, envio de fotos/arquivos, notificação push de mensagem nova com o app fechado e busca dentro das conversas (o texto é criptografado no banco).
