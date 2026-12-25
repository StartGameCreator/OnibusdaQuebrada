# WhatsApp CRM da Quebrada (ADR-086)

Atendimento por WhatsApp para todo o ecossistema. Um número de WhatsApp Business é atendido por **até 4 atendentes**. Um robô responde primeiro, usando dados reais do Ônibus da Quebrada, do Marceneiros e do Jornal (Notícias da Quebrada) e as dúvidas frequentes cadastradas.

- **Serviço:** Python, na pasta `whatsapp-crm/`.
- **Painel:** em `onibus.daquebrada.app.br/atendimento` (pasta `frontend/`, módulo `atendimento`).
- **Login:** o mesmo login Google do ecossistema. Não existe cadastro nem senha próprios.

## ⚠️ Conexão não oficial — leia antes de ligar

A conexão é feita pelo **WhatsApp Web, lendo um QR code** (biblioteca `neonize`/whatsmeow). Essa forma **não é a API oficial**: os termos do WhatsApp não permitem automação desse tipo, e **o número pode ser bloqueado** a qualquer momento, sem aviso.

Foi uma escolha do responsável pelo projeto, feita depois de ver essa alternativa. A API oficial da Meta (Cloud API) continua preparada no backend, desde o ADR-069.

O que o sistema faz para reduzir o risco:

- **Só responde a quem escreveu primeiro.** Não existe tela nem rota para mandar mensagem a um número que nunca falou com a gente, nem para fazer disparo em massa.
- **Limita o ritmo de envio.** O padrão é 20 mensagens por minuto, com intervalo mínimo de 1,5 s por conversa e "digitando…" antes de cada mensagem.
- **Respeita quem pediu para sair.** O cliente que envia **SAIR** deixa de receber respostas automáticas.
- **Deixa grupos, status e canais de fora** do CRM.
- **Recomendação:** use um número dedicado ao atendimento, nunca um número pessoal.

**Situação:** a conexão real com o WhatsApp **não foi testada** neste ambiente, porque o acesso à rede do WhatsApp é bloqueado aqui. O teste confirma que o conector monta o cliente e registra os eventos com o `neonize` instalado. Todo o resto (robô, fila, distribuição, painel, API, tempo real) foi testado com o **simulador**.

## Como funciona

1. **Chegada da mensagem.** O cliente escreve e a mensagem entra no CRM. Telefone e texto são gravados **criptografados** (Fernet). A busca por telefone usa um HMAC.
2. **Robô** (`wacrm/bot`). O robô identifica o assunto:
   - **Regras:** funcionam sem IA. São palavras-chave, menu numerado e códigos `PED-XXXXXXXX`.
   - **IA (Gemini, opcional):** só entra quando as regras não entendem, e **apenas classifica** a mensagem. Tudo o que ela devolve é conferido: a intenção precisa estar na lista, a dúvida frequente precisa existir e o código precisa ter o formato certo.
   - **O texto da resposta nunca vem da IA.** Ele é montado com os dados:
     - **Ônibus:** linhas e próximos horários pela API pública (`/lines`), com o link da linha.
     - **Marceneiros:** situação do pedido pelo endpoint interno `POST /api/v1/internal/whatsapp/order-status`. A situação **só é informada se o telefone do WhatsApp for o do cliente do pedido**. A comparação usa o DDD e os 8 últimos dígitos, porque o WhatsApp às vezes omite o 9. Para orçamento, a conversa passa para um atendente, junto com o link do site.
     - **Jornal:** últimas matérias, ou matérias sobre um assunto, pela API pública `/news/articles`.
     - **Dúvidas frequentes:** resposta cadastrada pelo administrador.
   - **Quando não há dado,** o robô diz que não encontrou e oferece um atendente. Se não entender duas vezes (o número é configurável), chama uma pessoa.
3. **Fila e distribuição.**
   - O cliente vai para a fila quando pede ("0", "atendente") ou quando o robô não consegue resolver.
   - A fila é distribuída automaticamente entre os atendentes **online**: primeiro quem tem menos conversas, respeitando o limite de conversas simultâneas de cada um.
   - Fora do horário configurado, o cliente recebe o aviso com o horário de atendimento.
4. **Atendimento.**
   - Ao responder, a conversa passa para quem respondeu e o robô para de responder nela.
   - Uma conversa assumida por um atendente não pode ser tomada por outro; só pode ser transferida.
   - Mensagens podem ser assinadas com o nome do atendente (`*Ana:*`).
   - Mensagens que falham ficam marcadas e podem ser reenviadas.
   - Uma resposta dada direto pelo celular aparece no histórico como "Pelo celular" e também tira o robô da conversa.
5. **CRM.** Cada contato tem:
   - nome, empresa, cidade, e-mail, origem, responsável, etiquetas e assunto;
   - negócios, tarefas e notas internas;
   - linha do tempo com conversas, negócios, tarefas e notas;
   - opção de bloqueio.

   Respostas rápidas são usadas digitando `/atalho`.
6. **Indicadores:**
   - conversas por período;
   - porcentagem resolvida só pelo robô;
   - mediana do tempo até a primeira resposta humana;
   - conversas por assunto;
   - mensagens por atendente;
   - o que o robô entendeu.
7. **Auditoria.** Atribuições, transferências, encerramentos, mudanças de configuração, atendentes, perguntas frequentes e ações de conexão ficam registrados.

## Vendas (ADR-096)

- **Hoje:** primeira tela. Mostra quem espera resposta e há quanto tempo, as tarefas atrasadas e do dia, os negócios sem próximo passo e os que passaram da data prevista. Para o administrador, também o que falta configurar.
- **Negócios:** cada oportunidade tem cliente, valor, responsável, previsão e etapa. No computador, arraste o cartão; no celular, use o seletor. Perder pede o motivo. O valor é opcional e nunca é estimado.
- **Negócio automático:** quando o cliente pede ao robô para anunciar ou um orçamento de móveis, o negócio entra na primeira etapa. Quem assume a conversa vira responsável. Pode ser desligado em Ajustes › Vendas.
- **Tarefas:** lembrete para a equipe, com aviso no aparelho enquanto o painel estiver aberto. **O cliente não recebe nada.**
- **Contatos:** busca, filtros, cadastro à mão e planilha (só administrador). Cadastrar não abre conversa: só dá para responder depois que a pessoa escrever.
- **Números › Vendas:** vendido, em aberto, taxa de fechamento, valor médio, tempo até fechar, motivos de perda e resultado por pessoa.
- **Ajustes › Vendas:** etapas do funil e motivos de perda.
- **Apagar dados (LGPD):** na ficha, só administrador. Apaga cadastro, conversas, negócios, tarefas e notas; fica só o registro na auditoria, sem dados da pessoa.

**Atualização:** ao reiniciar o serviço, as tabelas e colunas novas são criadas sozinhas, e cada contato que já tinha sido movido no funil antigo vira um negócio, uma única vez.

## Arquivos na conversa (ADR-097)

- **Receber:** foto, áudio, vídeo, documento e figurinha são baixados do WhatsApp e aparecem na conversa. A mensagem entra na hora; o arquivo chega logo depois.
- **Enviar:** foto (JPG, PNG, WebP), vídeo MP4, áudio, gravação de voz pelo microfone, PDF, Word, Excel, PowerPoint, ODT, ODS, TXT e CSV, com legenda. Sempre há uma prévia antes de enviar, e o envio conta no mesmo limite por minuto.
- **Privacidade:** a foto enviada vira um JPEG novo, sem os dados do aparelho nem a posição do GPS. Os arquivos ficam criptografados com a `WACRM_DATA_KEY` em `WACRM_MEDIA_PATH` (vazio = `/var/lib/wacrm/media`), fora da pasta pública, e só saem para quem tem acesso ao atendimento. Apagar os dados do cliente apaga também os arquivos.
- **Segurança:** só foto, áudio e vídeo de tipos conhecidos abrem na tela; qualquer outro arquivo é apenas baixado.
- **Servidor:** precisa do `ffmpeg` (áudio e vídeo) e do bloco do Nginx que aceita até 17 MB só nessa rota. A pasta cresce com o uso: acompanhe o disco e **inclua-a no backup**.

## Ficha, metas e satisfação (ADR-098)

- **Pedidos e anúncios nos sites:** a ficha mostra os pedidos do Marceneiros, as campanhas de publicidade e os anúncios do Carangos, Imóveis e Gambiras das contas com o telefone do cliente. Só aparece para quem já escreveu, e o CRM não guarda cópia. O telefone do cadastro é informado pela própria pessoa: confirme quem é antes de passar informação. Telefone novo ou trocado pode levar 10 minutos para aparecer. Usa o mesmo token interno da situação de pedido.
- **Metas do mês:** em Números › Vendas, o administrador define a meta da equipe e de cada atendente. Vale todo mês até mudar. Conta só negócio ganho com valor informado.
- **Pesquisa de satisfação:** ligada em Ajustes › Robô e distribuição (vem **desligada**). Ao encerrar, o cliente recebe uma pergunta de 1 a 5, junto da mensagem de encerramento. Só vai para quem foi atendido por uma pessoa, no máximo uma vez a cada 7 dias, e o atendente pode escolher "Só encerrar". A nota fica na conversa encerrada; qualquer outra mensagem abre conversa nova. Nota 1 ou 2 vira tarefa para quem atendeu. O resultado fica em Números › Atendimento.

## Lista de novidades (ADR-099)

- **Entrar:** em Contatos › Lista de novidades, copie o link ou baixe o QR code e poste no grupo, nos sites ou na loja. Quem toca manda "Quero receber novidades" e entra na lista, com data e origem. Só funciona com o número conectado.
- **Sair:** a pessoa responde SAIR ou "Não quero receber novidades". A equipe também pode tirar pela ficha, mas não pode incluir ninguém.
- **Sem extração de grupos:** o CRM ignora grupos e não lê os participantes.
- **Sem envio:** o CRM **não** manda mensagem para a lista (regra 22). O link de um canal do WhatsApp pode ir junto na confirmação.

## Acesso

| Quem | O que faz |
|---|---|
| Superadmin (papel `super_admin`, configurável em `WACRM_ADMIN_ROLES`) | Vê tudo. Pode se cadastrar como atendente em "Quero atender". Conecta e desconecta o número (QR code). Cadastra até 4 atendentes. Configura o robô, os horários e a distribuição. Edita as dúvidas frequentes e as respostas rápidas. Consulta a auditoria. Só responde clientes se também estiver cadastrado como atendente. |
| Atendente (cadastrado pelo e-mail da conta Google) | Atende as conversas, assume, transfere as próprias, devolve à fila, encerra, atualiza o funil e escreve notas. O vínculo com a conta é feito no primeiro acesso, pelo e-mail. |
| Qualquer outra conta | Não tem acesso. Vê a mensagem "Seu acesso ao atendimento não foi liberado". |

O token do ecossistema é conferido a cada pedido no Laravel (`GET /api/v1/me`), com cache de 60 s. O tempo real usa WebSocket com um **ticket de uso único** que vale 30 s, para o token não aparecer na URL.

## Instalação na VPS

```bash
# 1) Usuário e pastas (a sessão do WhatsApp é segredo)
sudo adduser --system --group --home /var/lib/wacrm wacrm
sudo install -d -o wacrm -g wacrm -m 700 /var/lib/wacrm

# 2) Ambiente Python
cd /var/www/onibus-da-quebrada/whatsapp-crm
python3 -m venv .venv && .venv/bin/pip install -r requirements.txt
sudo apt install ffmpeg          # obrigatório para enviar áudio e vídeo

# 3) Configuração
cp .env.example .env && chmod 600 .env && sudo chown wacrm .env
.venv/bin/python -m wacrm.keygen     # cole em WACRM_DATA_KEY e guarde no cofre (perder a chave = perder o histórico)
openssl rand -hex 32                 # o mesmo valor vai em ECOSYSTEM_INTERNAL_TOKEN (aqui) e WHATSAPP_CRM_INTERNAL_TOKEN (backend/.env)
# banco: crie um usuário wacrm no PostgreSQL com acesso ao banco do ecossistema (as tabelas wa_* são criadas na 1ª subida)

# 4) Backend
cd ../backend && php artisan config:cache

# 5) Processo e Nginx (já estão em infrastructure/)
sudo supervisorctl reread && sudo supervisorctl update && sudo supervisorctl status onibus-whatsapp-crm
sudo nginx -t && sudo systemctl reload nginx

# 6) Painel: no build do frontend, VITE_WHATSAPP_CRM_URL=https://api.daquebrada.app.br/whatsapp-crm/api
```

**Primeiro uso:**

1. Deixe `WACRM_CONNECTOR=simulator` e teste tudo em **Ajustes › Simulador**.
2. Mude para `WACRM_CONNECTOR=whatsapp_web` e reinicie o processo.
3. Em **Ajustes › Conexão**, leia o QR code com o celular do atendimento (WhatsApp Business › Aparelhos conectados).

**Rodar um processo só:** `--workers 1`. A sessão do WhatsApp vive dentro do processo; com dois processos, a conexão cai.

**Backup:** inclua as tabelas `wa_*` no backup do banco e a pasta `/var/lib/wacrm/media`. A sessão em `/var/lib/wacrm/` é opcional: sem ela, basta ler um novo QR code.

## Testes

```bash
cd whatsapp-crm && .venv/bin/pip install -r requirements-dev.txt && .venv/bin/python -m pytest -q   # 45 testes
cd ../backend && php artisan test --filter=WhatsappCrmInternal                                     # endpoint interno
```

Para rodar no PostgreSQL, crie um banco **só de teste** (ele é apagado a cada caso) e informe `WACRM_TEST_DATABASE_URL`.

Os testes Python cobrem:

- regras do robô, validação da saída da IA e limite de envio;
- acesso: só atendentes e superadmin, e no máximo 4 atendentes;
- respostas do robô com dados de ônibus, pedido e notícias;
- proteção do pedido de outra pessoa;
- fila, distribuição, tentativa de "roubar" conversa, transferência, falha e reenvio;
- arquivos recebidos e enviados, com criptografia, tipos recusados e reenvio;
- negócios, tarefas, contatos, relatório, planilha e exclusão de dados;
- pedidos e anúncios na ficha, metas do mês e pesquisa de satisfação;
- entrada e saída da lista de novidades;
- encerramento e reabertura;
- SAIR;
- criptografia no banco;
- mensagem repetida;
- busca por telefone;
- validação das configurações;
- auditoria;
- WebSocket com ticket.

## Limites conhecidos

- **Arquivos:** até 16 MB. Mensagem de visualização única não é guardada; localização e contato aparecem só como aviso. Arquivo que falhar ao baixar continua no celular do atendimento.
- **Esquema do banco:** as tabelas são criadas pelo próprio serviço (`create_all`). Coluna nova opcional entra em `ADDED_COLUMNS` (`wacrm/db.py`); outras mudanças de esquema precisam de migração manual, documentada aqui.
- **Processo único:** um processo atende um número; mais de um número exige mais de uma instância.
- **IA:** usa a `GEMINI_API_KEY` do servidor. O uso entra na conta Google dessa chave.
