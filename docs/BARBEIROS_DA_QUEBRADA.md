# Barbeiros da Quebrada (barbeiros.daquebrada.app.br, ADR-088)

Marketplace de barbearias da quebrada: o cliente acha a barbearia perto, marca horário com o barbeiro, entra na fila pelo celular, paga o sinal online (quando a barbearia liga), avalia e posta o corte num feed. A barbearia tem painel com agenda dos barbeiros, fila, caixa com comissão, clientes e campanhas. A loja de produtos masculinos vem de uma loja **Nuvemshop** da plataforma.

- Site: `barbeiros-web/` (React 19, Vite 7, Tailwind 4, porta 5191). Visual "barba & shop": preto, creme, amarelo da marca como latão, vermelho de poste de barbeiro, títulos em Oswald.
- API: `backend/app/Domains/Barbearia` (tabelas `bb_*`, migração 000070), controllers em `Api/V1/Barbeiros/` e `Api/V1/Admin/BarbeariaAdminController`.
- Superadmin: `frontend` → `/admin/barbeiros` (indicadores, barbearias, moderação, loja).
- Login: Google, conta única do ecossistema (`?app=barbeiros` na lista fechada `FRONTS`).

## Páginas do site

| Rota | O que tem |
|---|---|
| `/` | Busca, "perto de mim", barbearias, feed, produtos, chamada para barbearias |
| `/barbearias` | Busca por nome/bairro, filtros (aberta agora, fila aberta, serviço, cidade), ordem por distância ou nota |
| `/b/:slug` | Vitrine: fotos, serviços com preço, barbeiros, horário, cortes do feed, avaliações, seguir/ofertas, entrar na fila |
| `/b/:slug/agendar` | Serviços → barbeiro (ou qualquer um) → dia e horário livres → confirmar (cupom, observação, aceite de ofertas) → pagamento do sinal se exigido |
| `/fila/:token` | Posição na fila em tempo real, sem login (o link fica com o cliente) |
| `/meus-horarios` | Próximos e anteriores, cancelar dentro da janela, pagar sinal pendente, avaliar |
| `/avisos` | Avisos da conta: confirmações, ofertas das barbearias seguidas (com opção de sair) |
| `/feed`, `/feed/novo` | Mini rede social de cortes: postar foto (vira WebP), marcar barbearia e barbeiro, curtir, comentar, denunciar |
| `/loja`, `/loja/:id` | Produtos copiados da Nuvemshop; o botão leva ao produto na loja Nuvemshop, onde a compra acontece |
| `/para-barbearias` | Apresentação e cadastro da barbearia |
| `/painel/:id/*` | Painel da barbearia (abaixo) |

## Painel da barbearia

Papéis: dono, gerente, barbeiro, recepção. Cada tela confere a permissão no servidor (`ShopAccess`); o barbeiro vê só a própria agenda e as próprias comissões.

- **Hoje**: resumo do dia, próximo cliente, fila, vendas.
- **Agenda**: grade por barbeiro, encaixe pelo balcão, bloqueios (almoço, folga), mudar situação (chegou, atendendo, concluído, faltou, cancelado). Dois horários no mesmo minuto não passam: a reserva trava o barbeiro (`lockForUpdate`).
- **Fila**: abrir/fechar, chamar, atender, concluir, saiu; tempo estimado calculado pela duração dos serviços.
- **Caixa**: venda de serviços e produtos do balcão, desconto (limite para quem não é gerente), cupom, forma de pagamento, cancelamento com motivo, fechamento do dia com conferência da gaveta. Registro gerencial, sem valor fiscal.
- **Comissões**: por barbeiro e período, sobre o valor com desconto, percentual do barbeiro ou do serviço.
- **Clientes**: quem tem conta e já foi atendido (visitas, gasto, última visita, se aceita ofertas). Telefone e e-mail não aparecem (LGPD).
- **Campanhas**: novidade, desconto (cria cupom) ou produto, para todos os seguidores que aceitaram ofertas, sumidos há N dias ou quem fez um serviço. Entrega só dentro do site (aviso), nunca WhatsApp, SMS ou e-mail; até 4 envios a cada 30 dias.
- **Avaliações**: responder; **Serviços e produtos**; **Equipe** (convite por e-mail da conta, horários, comissão); **Vitrine** (dados, fotos, endereço, horários, regras de agendamento); **Pagamentos** (ligar a conta Mercado Pago da barbearia).

## Pagamento do sinal (Mercado Pago)

- Cada barbearia liga a **própria** conta (OAuth); o dinheiro vai direto para ela. A plataforma não cobra taxa.
- Checkout Pro com o token da barbearia. O horário fica "aguardando pagamento" por `pay_timeout_min` e é liberado sozinho (`barbeiros:expire-pending`, a cada 5 min).
- **Aprovação só pelo webhook assinado** (`MpSignature`), conferida em `/v1/payments/{id}` (valor e moeda). O retorno do navegador nunca aprova nada.
- Pago depois de cancelado → estorno automático. Cancelamento pelo cliente dentro da janela → estorno do sinal.
- Desligado por padrão: `BARBEARIA_CHECKOUT_ENABLED=false`. **Não testado com credenciais reais.**

## Loja Nuvemshop

Documentação oficial lida em 19/12/2026 (nuvemshop.dev): API `https://api.nuvemshop.com.br/2025-03/{store_id}`, cabeçalho `Authorization: Bearer` e `User-Agent` obrigatório, paginação por `Link` (até 200 por página), limite de 2 pedidos por segundo.

1. Criar o app no portal de parceiros da Nuvemshop, com permissão **read_products** e URL de redirecionamento `https://api.daquebrada.app.br/api/v1/barbeiros/nuvemshop/retorno`.
2. Preencher `NUVEMSHOP_APP_ID`, `NUVEMSHOP_CLIENT_SECRET` e `NUVEMSHOP_USER_AGENT` (ex.: `Daquebrada (contato@…)`).
3. No superadmin → Barbeiros → Loja: **Conectar loja** (instala o app na loja da plataforma; o código vale 5 minutos) e **Sincronizar agora**. Depois disso sincroniza a cada 30 minutos (`barbeiros:loja-sync`).
4. Produtos sem estoque ou despublicados somem da vitrine; a compra é sempre na Nuvemshop (carrinho, frete e pagamento de lá). **Não testado com uma loja real.**

## Feed e moderação

- Post com selo **verificado** quando ligado a um atendimento concluído naquela barbearia.
- A barbearia pode tirar a marcação dela de um post; o autor apaga o próprio post.
- 3 denúncias escondem o conteúdo até a decisão do superadmin (manter ou remover), tudo auditado.

## Segurança e privacidade

- Isolamento por barbearia em todas as rotas do painel (`access->member()`), conferido por `scripts/audit-tenant.py`.
- Nome e telefone do cliente de balcão, e tokens do Mercado Pago/Nuvemshop, gravados criptografados.
- Superadmin vê indicadores, vitrines e conteúdo denunciado; não vê agenda, caixa nem clientes das barbearias.

## Testes

- `php scripts/barbearia-selftest.php` — motores puros (horários livres, comissão, cupom, fila, regras de sinal e cancelamento, leitura da Nuvemshop): 7 grupos, 0 falhas aqui.
- `php artisan test --filter=Barbeiros` — 8 testes de fluxo (publicação e isolamento, agendamento sem duplicidade, caixa e comissão, fila, campanha com aceite e cupom, avaliação/feed/moderação, sincronização Nuvemshop com `Http::fake`, webhook com assinatura errada). **Rodar no servidor.**
- Site percorrido no navegador (computador e celular) com API simulada: todas as páginas sem erro de console.
