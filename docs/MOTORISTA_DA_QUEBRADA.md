# Motorista da Quebrada

**motorista.daquebrada.app.br** (`motorista-web/`, porta de desenvolvimento 5184). App de corridas no jeito da Uber, só que mais simples: carro, moto (mototáxi), entregas, carro grande (6 lugares) e fretes e mudanças, com motoristas da região. Backend em `App\Domains\Rides` (migração 000045, ADR-059, regra 19 do CLAUDE.md).

> Nada deste módulo foi executado nem testado. Google Maps e Mercado Pago dependem de chaves no `.env` e de testes com contas reais na VPS.

## Como funciona

**Passageiro**
1. Abre o site: o mapa mostra os motoristas disponíveis por perto (radar com posição aproximada, sem nome) e quantos há em cada categoria.
2. Marca embarque e destino (busca do Google pelo backend, lugares recentes ou "marcar no mapa" arrastando o pino).
3. Vê a lista de motoristas disponíveis com o **preço de cada um** (tabela própria), tempo até chegar, nota, veículo e formas de pagamento. A lista abre com o **menor preço primeiro** (empate: o mais perto) e pode ser ordenada por mais perto ou melhor nota; quem escolhe é o passageiro. Cada motorista mostra a taxa por km ao lado do total, e o passageiro pode definir até quanto aceita pagar por km para ver só quem está dentro do limite. Se o preço subir depois da cotação, o pedido é recusado e a tela mostra o novo valor.
4. Escolhe o motorista e a forma de pagamento (dinheiro, Pix ou maquininha do motorista). Entregas e fretes pedem o que será levado, quem recebe e o tamanho; fretes podem ter ajudantes.
5. O motorista tem 40 s para aceitar. Se recusar ou não responder, o passageiro escolhe outro.
6. Acompanha o carro no mapa, confere a placa e diz o **PIN de 4 números** para a viagem começar. Chat da corrida, "Compartilhar viagem" (link para família, válido até 1 h depois do fim) e botão de emergência 190.
7. No fim: valor a pagar, chave Pix do motorista (aparece só com a viagem em andamento), avaliação e cupons de lojas liberados.

**Motorista**
1. Entra com a conta Google, preenche dados (cidade pelo IBGE), veículos (placa antiga ou Mercosul, categorias que atende) e envia CNH com EAR, CRLV de cada veículo, antecedentes e selfie com a CNH.
2. Monta a tabela de preço por categoria (bandeirada, km, minuto, mínima e ajudante no frete) com simulação. Em **Dirigir agora**, um botão deslizante muda só o valor do km, com a contagem real de corridas pedidas na última hora e de motoristas disponíveis perto. Corrida já pedida mantém o preço.
3. Escolhe formas de pagamento e a chave Pix. Pode ligar a conta Mercado Pago (estrutura para a próxima fase; nada é cobrado pelo app agora).
4. Manda para a equipe. Aprovado, fica **Disponível** no painel "Dirigir": o site envia a posição a cada 10 s só com a tela aberta (tela fica acesa), recebe o pedido com contagem regressiva, aceita, navega pelo Google Maps ou Waze, marca "Cheguei", digita o PIN, conclui (pode baixar o valor, nunca aumentar) e avalia o passageiro.
5. Vê corridas feitas, ganhos por dia e por forma de pagamento e adere (ou não) a promoções de desconto.

**Equipe** (`/admin/motorista`): fila de cadastros, documentos (arquivo privado, cada abertura auditada), veículos, aprovar/recusar/suspender com recado, radar ao vivo com posição exata (auditado), corridas por status ou código e promoções.

## Promoções com lojistas da quebrada
- **Cupom da loja** (`store_coupon`): ao concluir uma corrida, o passageiro recebe o cupom (código fixo ou um por pessoa), opcionalmente só se a corrida terminar a até X metros da loja. Não custa nada ao motorista.
- **Desconto na corrida** (`ride_discount`): porcentagem ou valor fixo (com teto), por categoria, cidade/UF e período. Só vale com motoristas que **aderirem** no painel deles — o desconto sai do preço do motorista e aparece já descontado na lista do passageiro.
- A loja é ligada por link (`merchant_url`, ex.: página no Lojas da Quebrada). O projeto Lojas da Quebrada não é alterado.

## Google Maps Platform
- Backend (`GOOGLE_MAPS_SERVER_KEY`, restringir por IP da VPS): Places API (New) para sugestões e detalhes, Geocoding API para o endereço de um ponto, Routes API para distância, tempo e traçado. Respostas em cache (rota 10 min; endereço e lugar 24 h).
- Site (`VITE_GOOGLE_MAPS_BROWSER_KEY`, restringir ao domínio): mapa com Maps JavaScript API. Sem chave, o mapa usa MapLibre (`VITE_MAP_STYLE_URL`).
- Sem chave de servidor, a busca de endereço fica desligada (só "marcar no mapa") e a rota vira estimativa (linha reta × 1,35 a 24 km/h), indicada como "estimativa" na tela.

## Mercado Pago (estrutura, desligado)
- OAuth por motorista: `POST /motorista/painel/mercadopago/conectar` devolve a URL de autorização; o retorno (`GET /motorista/mercadopago/callback`) troca o código pelo token e guarda `access_token`/`refresh_token` criptografados.
- `config('onibus.rides.checkout_enabled')` fica `false`. Cobrar pelo app exige implementar a preferência de pagamento com o token do motorista, webhooks e testes com contas reais — **não declarar como pronto antes disso**.

## Configuração
Backend `.env`:
```
MOTORISTA_FRONTEND_URL=https://motorista.daquebrada.app.br
GOOGLE_MAPS_SERVER_KEY=
MERCADOPAGO_CLIENT_ID=
MERCADOPAGO_CLIENT_SECRET=
MERCADOPAGO_REDIRECT_URI=https://api.daquebrada.app.br/api/v1/motorista/mercadopago/callback
```
`motorista-web/.env`: `VITE_API_URL`, `VITE_REVERB_*`, `VITE_MAP_STYLE_URL`, `VITE_GOOGLE_MAPS_BROWSER_KEY`, `VITE_GOOGLE_MAPS_MAP_ID` (opcional).

Agenda (`routes/console.php`): `motorista:expire-requests` (a cada minuto) e `motorista:sweep-drivers` (a cada 5 min).

DNS: registro `motorista` apontando para a VPS; incluir `-d motorista.daquebrada.app.br` no certbot (lista em `infrastructure/nginx/production.conf`).

## Privacidade e segurança
- Posição do motorista só com o site aberto e disponível; apagada ao ficar indisponível ou pela agenda quando para de mandar sinal.
- Radar público: posição arredondada (~110 m), sem nome nem placa. Equipe vê a posição exata, com auditoria.
- Telefones não aparecem para ninguém fora da equipe; conversa pelo chat da corrida. Telefone de quem recebe a entrega fica criptografado e só aparece ao motorista da corrida.
- Documentos em disco privado; antecedentes e selfie apagados depois da aprovação.
- Limites: 20 pedidos por hora por passageiro, 6 tentativas de PIN por corrida.

## Pendências
Ver `docs/PENDENCIAS.md` (seção Motorista): chaves do Google, credenciais do Mercado Pago, regras municipais de transporte por aplicativo e mototáxi, termos de uso.

## App Android
O app nativo fica em `motorista-app/` (React Native + Expo). Como gerar o APK: `motorista-app/README.md`.
