# Gambiras da Quebrada — gambiras.daquebrada.app.br

Classificados do ecossistema Daquebrada no estilo dos grandes sites de classificados, com a identidade da marca (amarelo, preto e branco). "Gambira" é troca: aqui dá para **vender**, fazer **gambira** (trocar), **doar** ("desapega") e oferecer **serviços da quebrada**.

> Endereço usado: **gambiras.daquebrada.app.br** (o domínio da Daquebrada é `.app.br`; se vocês tiverem também `daquebrada.com.br`, ele pode redirecionar para cá). O endereço é configurável em `GAMBIRAS_FRONTEND_URL`.

## O que NÃO entra

- **Veículos** (carro, moto, caminhão…): vão no Carangos da Quebrada (`carangos-web/`, ver `docs/CARANGOS_DA_QUEBRADA.md`); a mensagem de recusa aponta para lá. Peças, capacetes e acessórios podem.
- **Imóveis**: vão para o **Imóveis da Quebrada**; a mensagem de recusa já leva o link.
- **Proibidos**: armas, munição, simulacros, drogas, remédios controlados, anabolizantes, venda de animais (adoção pode, como doação), documentos, contas, cartões, chips, seguidores, falsificados/réplicas/sem procedência.

A checagem fica em `app/Domains/Gambiras/Support/ListingRules.php` (palavras inteiras, sem acento) e roda ao criar e ao editar. As listas devem ser ajustadas pela moderação com o uso real.

## Diferenciais

- **Gambira de verdade**: o anúncio diz o que a pessoa "topa receber"; no chat, quem se interessa toca em **Propor gambira** e oferece um anúncio seu. O anunciante aceita ou recusa com um toque.
- **Proposta de preço** no chat, com aceitar/recusar.
- **Ponto de encontro seguro**: cada anúncio sugere os **terminais de ônibus oficiais (validados)** mais perto, com link "Como chegar" para o Ônibus da Quebrada. Nenhum terminal é inventado: sem dado validado, a seção não aparece.
- **Selo de confiança**: nota (1–5), negócios fechados, tempo de casa e aviso de "conta nova".
- **Negócio fechado → avaliação**: o anunciante marca "fechei com esta pessoa"; o anúncio sai do ar e os dois podem se avaliar.
- **Subir anúncio** grátis a cada 7 dias; anúncio fica 30 dias.
- **Desapega** (doações) e **Serviços da quebrada** com vitrines próprias na capa.
- Fotos em **WebP** (320/640/1280 px), sem metadados, reduzidas no celular antes do envio.
- Localização sempre **aproximada** (~500 m); o ponto marcado é arredondado antes de salvar.

## Segurança

- Só **maiores de 18** (declaração no perfil) anunciam e conversam.
- Anúncios com **sinais de golpe** (Pix antecipado, "envio após pagamento", link externo), **valor acima de R$ 5.000** ou **conta nova com valor acima de R$ 1.000** vão para **análise** antes de publicar.
- Toda conversa começa com um aviso automático de segurança.
- Chat criptografado no banco; **bloqueio** vale no ecossistema todo; **denúncia** de conversa leva à moderação só as últimas 25 mensagens.
- Limites: 15 anúncios novos/dia, 60 ativos, 40 conversas novas/dia, 20 mensagens/min.
- Moderação em **Administração → Gambiras: moderação**: fila de análise, denúncias (golpe e proibidos primeiro), tirar do ar, suspender/reativar conta (suspensão tira todos os anúncios).

## Telas (`gambiras-web/`)

Capa (busca, categorias, gambiras da semana, desapega, serviços, recém-chegados, "como funciona"), busca e categorias com filtros na URL, página do anúncio, perfil público com avaliações, chat (lista + conversa), meus anúncios, editor com fotos, favoritos, regras, segurança, privacidade. Menu lateral do ecossistema e Messenger, como nos outros sites.

## API

Público: `GET /gambiras/catalog|home|search|{id}|sellers/{id}|og/{id}`, `POST /gambiras/{id}/report`.
Logado: `/gambiras/me/profile|listings|chats|favorites` (ver `docs/openapi.yaml`).
Moderação: `/admin/gambiras/queue|listings/{id}/decide|reports|users/{id}/ban`.
