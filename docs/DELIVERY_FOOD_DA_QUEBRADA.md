# Delivery Food da Quebrada (ADR-107)

Marketplace de entrega em **https://deliveryfood.daquebrada.app.br**: a pessoa escolhe a loja, faz o pedido, paga e acompanha; a loja recebe e prepara; o entregador leva. Começa por Luziânia, Cidade Ocidental, Valparaíso de Goiás e Novo Gama.

Entrada só com Google, a conta única da Daquebrada (escolha de Jones em 26/12/2026). Olhar lojas, cardápio, preços e taxa não pede conta.

## Onde fica cada coisa

| Peça | Lugar |
|---|---|
| Site, painel da loja e do entregador | `delivery-web/` (React, PWA) |
| Painel da equipe | `/admin/delivery` no `frontend/` |
| Regras e serviços | `backend/app/Domains/Delivery/` (tabelas `dl_*`, migração 000088) |
| Contas de dinheiro, taxa, desconto, comissão, nota e estados do pedido | `Engine/` (PHP puro), casos em `backend/tests/Delivery/engine_cases.php` |
| Rotas | `/api/v1/delivery/*` e `/api/v1/admin/delivery/*` |
| Endereços do site | `/`, `/lojas`, `/busca`, `/mapa`, `/cidade/{nome}`, `/categoria/{nome}`, `/loja/{nome}`, `/sacola`, `/finalizar`, `/pedido/{codigo}`, `/painel`, `/painel/{id}`, `/entregador`, `/cadastrar` |

## Quem faz o quê

- **Cliente:** busca, filtros, mapa, sacola de uma loja por vez, endereços, cupom, pontos, acompanhamento, mensagens, avaliação, favoritos, pedir de novo, pedido de reembolso.
- **Loja (`/painel`):** Pedidos, Cardápio, Promoções, Atendimento, Avaliações, Relatórios, Meus pagamentos, Entregadores, Funcionamento, Dados da loja e Equipe. Funções: responsável, gerente, atendente, caixa, cozinha e expedição (`DlCatalog::MEMBER_PERMS`). A cozinha não vê dados do cliente.
- **Entregador (`/entregador`):** cadastro com documentos, botão de disponível, entregas, rota, código de entrega, ganhos e histórico.
- **Equipe (`/admin/delivery`):** indicadores, lojas, entregadores, pedidos, atendimento, avaliações, denúncias, categorias e cidades, pagamentos, comissão e planos, divulgação, relatórios, usuários, integrações, configurações e auditoria. Papel novo: `delivery_admin`. Permissões em `DlCatalog::PERMS`.

## Como o pedido anda

`Aguardando pagamento → Pagamento pendente → Pagamento aprovado → Pedido recebido → Pedido aceito → Em preparação → Aguardando entregador → Entregador atribuído → Saiu para entrega → Entregue`. Na retirada, `Em preparação → Pronto para retirada → Entregue`. Também: `Cancelado`, `Reembolso solicitado` e `Reembolsado`. Pedido pago na entrega começa em `Pedido recebido`.

- Quem pode levar de um estado a outro está só em `Engine/OrderFlow`. Cada mudança grava um evento com quem fez e quando.
- Preço, taxa e desconto são recalculados no servidor na hora do pedido. Se o total mudou, o cliente vê o novo antes de confirmar. O pedido guarda cópia de nome, preço e opções de cada item.
- Toque duplo não duplica: cada envio leva uma chave única por pessoa.
- O estoque é separado na criação e volta no cancelamento.
- A entrega termina com o código de 4 números que só o cliente vê.
- Pedido pago e cancelado é devolvido pela API do Mercado Pago. Sem devolução confirmada, continua "Reembolso solicitado".

## Pagamento na conta de cada loja

Em **Meus pagamentos → Conectar Mercado Pago**, o responsável entra na conta dele no Mercado Pago (OAuth com PKCE). O cliente paga ao lojista: a cobrança é criada com o token daquela loja e a página de pagamento é a do próprio Mercado Pago, sem cartão passar por aqui.

- Tokens criptografados por loja, nunca devolvidos pela API. Uma conta do Mercado Pago atende uma loja.
- Pagamento só vira aprovado depois da consulta à API do Mercado Pago, conferindo referência, valor, moeda e conta. A volta do navegador não aprova nada.
- O aviso do Mercado Pago precisa de assinatura válida, é gravado e processado uma vez. A cada minuto, o que ficou pendente é conferido na API.
- Dinheiro, maquininha e Pix direto à loja aparecem se a loja marcar, sempre como "pago na entrega". Quem confirma é a loja.

### Comissão

Começa sem nenhuma: a equipe cria a regra em Comissão e planos (por loja, plano, categoria ou geral). O pedido guarda a regra do dia. Há dois jeitos:

- **Anotar no acerto da loja (padrão):** o valor entra no acerto e a equipe registra quando recebeu.
- **Separar no pagamento (split):** o Mercado Pago só permite a contas elegíveis, com identificação completa e ligação por OAuth. Conectar a conta não garante isso. Só ligar depois do teste.

Documentação do Mercado Pago lida em 26/12/2026: split 1:1 (`/developers/pt/docs/split-payments/split-1-1/prerequisites`) e avisos (`/developers/pt/docs/your-integrations/notifications/webhooks`).

### Para ligar o pagamento pelo site

1. No [painel de desenvolvedor do Mercado Pago](https://www.mercadopago.com.br/developers/panel/app), criar ou abrir a aplicação de marketplace, com Checkout Pro e fluxo OAuth com PKCE.
2. URL de redirecionamento: `https://api.daquebrada.app.br/api/v1/delivery/mercadopago/retorno`.
3. Webhook: `https://api.daquebrada.app.br/api/v1/delivery/mercadopago/webhook`, com os eventos de pagamentos e de contestações.
4. No `backend/.env` do servidor: `MERCADOPAGO_CLIENT_ID`, `MERCADOPAGO_CLIENT_SECRET`, `MERCADOPAGO_WEBHOOK_SECRET` e `DELIVERY_MP_REDIRECT_URI` (o endereço do passo 2). Depois `php artisan config:cache`.
5. Criar contas de teste de vendedor e comprador, ligar a loja de teste e passar por: Pix, cartão aprovado, cartão recusado, pagamento pendente, cancelamento com devolução e contestação.
6. Só então `DELIVERY_CHECKOUT_ENABLED=true` e `config:cache`. Antes disso o site mostra apenas pagamento na entrega.

As variáveis `MERCADOPAGO_*` são as mesmas do Motorista e dos Marceneiros; os endereços de retorno e de aviso são próprios.

## Entregas

- **Da loja:** o entregador se cadastra, é aprovado pela equipe e passa o código à loja, que o adiciona com o valor por entrega. Quem paga é a loja, por fora; o sistema registra os dois lados.
- **Entregadores do Delivery Food:** desligado em cada cidade até a equipe informar quanto o entregador ganha. Ligado, o pedido pronto é oferecido aos mais próximos disponíveis.
- **Outro serviço:** a loja chama por fora e registra nome e link de rastreio (só endereços da lista `TRACKING_HOSTS`). Não há API contratada: Uber Direct exige contrato e credencial, e não foi encontrada API pública do 99Entrega.

**Posição:** só com o entregador disponível e a página aberta. Guarda-se só a última, apagada ao desligar. O cliente vê apenas com o pedido a caminho, sempre com o horário; posição antiga não aparece como ao vivo. O navegador não envia posição com a tela fechada, e o painel avisa.

**Taxa:** fixa, por distância ou por bairro, com raio, mínimo, grátis a partir de um valor e acréscimo por horário. A distância é em linha reta entre os pontos marcados no mapa.

## Avisos

Sempre dentro do site. No aparelho com as chaves `WEBPUSH_VAPID_*`; por e-mail com o servidor de e-mail configurado. O resultado de cada envio fica gravado: "enviado" só quando o serviço aceitou. WhatsApp automático não existe aqui: o botão abre a conversa com a loja.

## Dados pessoais

- Nome, celular, endereço, recados e mensagens criptografados. Dois anos depois do pedido são apagados; ficam os valores.
- Documentos do entregador em disco privado, vistos só pela equipe com registro na auditoria e apagados após a decisão. CPF e CNPJ criptografados.
- A equipe vê o pedido sem nome, celular nem endereço do cliente.
- Visitas contadas só como soma do dia.
- Apagar a conta Daquebrada apaga os dados pessoais também aqui.

## Colocar no ar

1. DNS: registro A `deliveryfood` → `189.24.31.219`.
2. `php artisan migrate --force` (000088) e `php artisan db:seed --class=RolesAndPermissionsSeeder --force`. Se as cidades não aparecerem, `php artisan db:seed --class=DeliveryRegionSeeder --force`.
3. `backend/.env`: `DELIVERY_FRONTEND_URL=https://deliveryfood.daquebrada.app.br` e `DELIVERY_MP_REDIRECT_URI`. O `APP_URL` da API não muda: ela é a mesma de todos os sites.
4. `delivery-web/.env.production` com `VITE_API_URL`, build do `delivery-web` e dos outros sites (o link novo aparece neles).
5. Bloco do Nginx e domínio na linha do Caddy (`docs/PRODUCAO_VPS.md`).
6. Reiniciar o Horizon e o agendador: os tempos do pedido e a conferência de pagamento dependem deles.

Lista completa em `docs/CHECKLIST_VPS.md`.

## Para quem programa

- Toda rota do painel da loja passa por `DlAccess::store($user, $id, $perm)`; toda rota de entregador por `DlAccess::courier`. O `scripts/audit-tenant.py` confere.
- Mudança de estado só por `OrderService::move`; dinheiro no acerto só por lançamento novo em `dl_ledger`.
- Testes: `php artisan test --filter=Delivery` e `php scripts/delivery-selftest.php`.
- Computador local: porta 5195.

## Ainda não testado ou não incluído

- Mercado Pago real (OAuth, Checkout Pro, webhook, devolução, contestação e split): testado só com respostas simuladas.
- Login Google no domínio novo, aviso no aparelho, e-mail e mapa do OpenStreetMap dentro do ambiente de programação (rede bloqueada).
- Celular e GPS físicos, impressora de cozinha e servidor de produção.
- Despacho automático por operador externo, pedido agendado, nota fiscal e cobrança automática de comissão e de planos: não fazem parte desta entrega.
