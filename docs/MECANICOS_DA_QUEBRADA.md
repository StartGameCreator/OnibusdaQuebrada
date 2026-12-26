# Mecânicos da Quebrada

Marketplace de oficinas mecânicas, com mapa, avaliações e agendamento pelo site. Endereço: `mecanicos.daquebrada.app.br`. Código: `mecanicos-web/` (site e painel da oficina), `App\Domains\Mecanica` (regras), tabelas `me_*` (migração 000085) e `/admin/mecanicos` (equipe). Decisão: ADR-102.

Visual: o padrão do ecossistema (barra amarela, menu lateral e mosaico). A marca é o carro no elevador.

## Quem usa o quê

| Pessoa | Onde | O que faz |
|---|---|---|
| Visitante | site público, sem login | mapa e lista, filtros, página da oficina, WhatsApp, ligação, rota, vídeos e pedido de horário |
| Cliente com conta | `/meus-agendamentos` | guarda e acompanha agendamentos, avisos e avaliação |
| Mecânico | `/cadastrar` e `/painel` | uma ou mais oficinas: dados, fotos, vídeos, serviços, agenda, respostas, números, Google e equipe |
| Equipe | `/admin/mecanicos` | aprovação, moderação, especialidades, cidades, pessoas, destaque, integrações, planilha e auditoria |

Papéis da equipe (além do superadministrador): **Administrador do Mecânicos** faz tudo, menos nomear administradores e ver a auditoria; **Moderador** cuida de cadastros e conteúdo; **Comercial** cuida de destaque e planilha.

Papéis da oficina: **Responsável** faz tudo; **Gerente** faz tudo, menos equipe e Google; **Atendente** só vê e trata agendamentos. O convite é pelo e-mail e só vale depois de aceito.

## Situação do cadastro

Rascunho → Pendente → Em análise → Aprovado, Rejeitado (com motivo, pode corrigir e reenviar) ou Suspenso. Só aprovada aparece no site. O responsável pode tirar do ar e voltar quando quiser.

## Agenda

- **O banco é a fonte da verdade.** O Google Agenda bloqueia horários e recebe os eventos, mas o agendamento existe mesmo se o Google falhar.
- Os horários livres saem do motor `Engine\Slots`: funcionamento, almoço, folgas, feriados, férias, bloqueios, duração, intervalo, antecedência, limite por dia, veículos ao mesmo tempo e recursos (mecânico, elevador, box).
- O pedido confere tudo de novo dentro de uma transação que trava a oficina. Dois pedidos para o mesmo horário: um entra, o outro recebe "Este horário não está mais livre".
- Pedido pendente segura o horário até a oficina responder. A oficina pode ligar a confirmação automática; com o Google Agenda dela fora do ar, o pedido fica pendente mesmo assim.
- O cliente acompanha por um link próprio, sem precisar de conta, e pode cancelar ou remarcar até o prazo da oficina.
- **Mudança feita no Google** (evento apagado ou movido) vira conflito: a oficina escolhe qual horário vale. Nada muda sozinho.
- Envio ao Google que falha fica pendente e é repetido, com registro em Google › Registro das sincronizações.

## Google: três coisas separadas

| Recurso | Para quê | O que precisa |
|---|---|---|
| Places e Maps | achar a oficina no cadastro, mapa e nota do Google | chaves de servidor e de navegador, faturamento |
| Google Agenda | bloquear horários e criar eventos | Calendar API e verificação do aplicativo pelo Google |
| Perfil da Empresa | provar que a oficina é da pessoa | aprovação do Google para usar as APIs |

- Do Google só se guarda o código do lugar (Place ID). Nome, endereço e nota são buscados na hora e não ficam no banco.
- A nota do Google só aparece com o mapa do Google, como os termos dele pedem. Sem a chave de navegador, o site usa o OpenStreetMap e mostra só o botão "Ver no Google".
- A nota do Google e a do Da Quebrada nunca são somadas, e o mecânico não edita nenhuma das duas.
- Situação: **Localização encontrada no Google** (escolheu na busca), **Cadastro reivindicado** (diz que é dele) e **Propriedade comercial verificada** (o Perfil da Empresa confirmou, ou a equipe conferiu um documento e registrou o que viu). Trocar o lugar derruba a verificação.
- `MECANICOS_GOOGLE_DAILY_LIMIT` limita as consultas por dia. Zero desliga.

## Avaliações

Cinco notas (atendimento, qualidade, prazo, organização e custo-benefício), uma por pessoa e oficina, sempre com conta. Quem teve atendimento concluído ganha o selo "Cliente com serviço realizado". A oficina responde, mas não apaga. Denúncia vai para a equipe; três denúncias escondem a avaliação até a conferência. Quem trabalha na oficina não pode avaliá-la.

## Regras que não mudam sem aprovação

- O WhatsApp e o site abrem por redirecionamento do servidor, que conta o toque. O número do WhatsApp não vai na API pública.
- Os números contam uma vez por pessoa a cada 30 minutos, só como soma do dia.
- Tokens do Google, documento, responsável, e-mail, telefone, placa e descrição do problema são criptografados. A equipe acompanha agendamentos sem ver os dados do cliente.
- O cliente pode apagar os próprios dados do agendamento pelo link. A oficina perde o contato, e o evento sai do Google.
- A localização só é usada quando a pessoa toca em "Perto de mim" e não é guardada.
- Vídeo só do YouTube: guarda-se o código do vídeo, nunca HTML, e o player é o sem cookies.
- Destaque pago aparece como "Patrocinado". Nada é cobrado pelo sistema.
- Aviso só é marcado como enviado depois que o servidor de e-mail aceita. Mensagem automática de WhatsApp não existe até haver provedor oficial.

## Cidades

Luziânia, Cidade Ocidental, Valparaíso de Goiás e Novo Gama já têm página (`/oficinas/luziania-go` etc.). Cidade nova: `/admin/mecanicos`, aba Especialidades e cidades. Entra no menu, no sitemap e na busca, sem mexer no código.

## Busca e compartilhamento

O nginx entrega a robôs uma página pronta com título, foto, texto e dados schema.org (`AutoRepair`), por `/api/v1/mecanicos/og/...`. A nota do Google nunca entra no schema.org. O sitemap sai de `/sitemap.xml`. Painel, login e links de agendamento ficam fora da busca.

## Conferência

`php scripts/mecanicos-selftest.php` (contas feitas à mão, sem Laravel) e `php artisan test --filter=Mecanicos`.

## Para publicar

Siga a seção Mecânicos em `docs/CHECKLIST_VPS.md`.
