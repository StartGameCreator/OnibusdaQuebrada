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
   - nome no CRM, etapa do funil (Novo, Em atendimento, Qualificado, Proposta, Ganho, Perdido), etiquetas e assunto;
   - notas internas;
   - histórico de todos os atendimentos;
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

## Acesso

| Quem | O que faz |
|---|---|
| Superadmin (papel `super_admin`, configurável em `WACRM_ADMIN_ROLES`) | Vê tudo. Conecta e desconecta o número (QR code). Cadastra até 4 atendentes. Configura o robô, os horários e a distribuição. Edita as dúvidas frequentes e as respostas rápidas. Consulta a auditoria. Só responde clientes se também estiver cadastrado como atendente. |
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
sudo apt install ffmpeg          # o neonize avisa se faltar (usado para mídia)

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

1. Deixe `WACRM_CONNECTOR=simulator` e teste tudo em **Configurações › Simulador**.
2. Mude para `WACRM_CONNECTOR=whatsapp_web` e reinicie o processo.
3. Em **Configurações › Conexão**, leia o QR code com o celular do atendimento (WhatsApp Business › Aparelhos conectados).

**Rodar um processo só:** `--workers 1`. A sessão do WhatsApp vive dentro do processo; com dois processos, a conexão cai.

**Backup:** inclua as tabelas `wa_*` no backup do banco. A sessão em `/var/lib/wacrm/` é opcional: sem ela, basta ler um novo QR code.

## Testes

```bash
cd whatsapp-crm && .venv/bin/pip install -r requirements-dev.txt && .venv/bin/python -m pytest -q   # 13 testes
cd ../backend && php artisan test --filter=WhatsappCrmInternal                                     # endpoint interno
```

Os testes Python cobrem:

- regras do robô, validação da saída da IA e limite de envio;
- acesso: só atendentes e superadmin, e no máximo 4 atendentes;
- respostas do robô com dados de ônibus, pedido e notícias;
- proteção do pedido de outra pessoa;
- fila, distribuição, tentativa de "roubar" conversa, transferência, falha e reenvio;
- funil e notas;
- encerramento e reabertura;
- SAIR;
- criptografia no banco;
- mensagem repetida;
- busca por telefone;
- validação das configurações;
- auditoria;
- WebSocket com ticket.

## Limites conhecidos

- **Mídia:** fotos, áudios e documentos que chegam aparecem como "[imagem]", "[áudio]" etc. O atendente vê o conteúdo no celular. Baixar e mostrar mídia no painel não foi feito.
- **Esquema do banco:** as tabelas são criadas pelo próprio serviço (`create_all`). Mudanças futuras de esquema precisam de migração manual, documentada aqui.
- **Processo único:** um processo atende um número; mais de um número exige mais de uma instância.
- **IA:** usa a `GEMINI_API_KEY` do servidor. O uso entra na conta Google dessa chave.
