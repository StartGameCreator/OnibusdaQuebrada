# Botecos da Quebrada

Guia de bares, restaurantes e lanches da quebrada, com o concurso gastronômico **Comida de Boteco's da Quebrada**. Endereço: `botecos.daquebrada.app.br`. Código: `botecos-web/` (site, painel do lojista e área do jurado), `App\Domains\Botecos` (regras), tabelas `bt_*` (migração 000083) e `/admin/botecos` (equipe). Decisão: ADR-100.

Visual: o padrão do ecossistema (amarelo `#FFD500`, preto `#171717`, cinza claro, fonte do sistema), com a barra amarela, o menu lateral e o mosaico iguais aos do Gambiras. A marca é a caneca de chopp no quadrado amarelo; a imagem de compartilhamento sai de `scripts/generate-og-images.py`.

## Quem usa o quê

| Pessoa | Onde | O que faz |
|---|---|---|
| Visitante | site público, sem login | busca por prato, lugar ou bairro, categorias, "perto de mim", mapa, página do estabelecimento, concurso |
| Lojista | `/cadastrar` e `/painel` (conta Google do ecossistema) | dados, ponto no mapa, horário, fotos, cardápio, números da página, inscrição no concurso, prêmios e selos |
| Jurado | `/jurado` (conta Google do e-mail convidado) | aceita o convite, vê as visitas e envia a ficha pelo celular |
| Equipe | `/admin/botecos` e `/admin/botecos/concurso` | aprovação, listas, patrocinadores, planos, edições, jurados, visitas, notas, resultado, prêmios e relatórios |

Papéis da equipe (além do superadministrador): **Administrador do Botecos** faz tudo; **Moderador** cuida só dos cadastros e fotos; **Comercial** cuida de patrocinadores, planos, destaques e relatórios. As notas só aparecem para quem organiza o concurso.

## Caminho completo

1. O lojista preenche o cadastro e envia. Falta algo obrigatório: a tela diz o quê.
2. A equipe aprova, ou pede ajuste com o motivo.
3. O estabelecimento aparece na busca, no mapa e no sitemap, com página própria em `/estabelecimento/nome-do-boteco`.
4. O visitante chama no WhatsApp ou abre a rota. O clique é contado no servidor, e o número nunca vai na página.
5. A equipe cria a edição (datas, regulamento, categorias, pesos e desempates) e publica.
6. O lojista inscreve um prato e aceita o regulamento. A equipe aprova a inscrição.
7. A equipe convida os jurados e distribui as visitas. O sistema não deixa jurado avaliar o próprio estabelecimento.
8. O jurado visita, preenche 16 notas (4 critérios com 4 itens, de 0 a 10, de meio em meio ponto) e envia.
9. O sistema calcula médias e classificação. Terminado o período, a equipe publica o resultado, que fica congelado.
10. Os prêmios por colocação são entregues automaticamente aos vencedores, com certificado, selo e, se o prêmio tiver, destaque no portal por um período.

## Regras que não mudam sem aprovação

- **Ficha enviada não se altera.** Cada ficha tem uma assinatura (HMAC) encadeada com a anterior da mesma edição, e o painel avisa se algo foi mexido no banco. Engano se resolve com anulação com motivo, que libera uma ficha nova e fica no histórico.
- **Notas individuais e comentários dos jurados são internos.** O público vê só a média. Cada consulta às fichas é auditada.
- **Classificação parcial** só aparece se a edição permitir.
- **Privacidade:** responsável, e-mail e razão social são criptografados. A posição do visitante serve só para calcular a distância e não é guardada; a do jurado vira só a distância até o endereço. As fotos da visita ficam em disco privado.
- **Google Meu Negócio:** é só um link. O cadastro não dá acesso à conta Google do estabelecimento.
- **Destaque pago** aparece como "Patrocinado"; destaque ganho no concurso, como "Destaque premiado". Preço só no banco, e nada é cobrado pelo sistema: a equipe liga o plano depois de receber.

## Nota e desempate

Média do critério = média dos 4 itens. Média da ficha = média dos critérios pelo peso da edição (peso 1 para todos, se nada for mudado). Nota do participante = média das fichas válidas, com 2 casas. O empate segue a ordem escolhida na edição. As contas de conferência foram feitas à mão em `backend/tests/Botecos/engine_cases.php` e rodam com `php scripts/botecos-selftest.php`.

## Busca e compartilhamento

O nginx entrega a robôs (Google, WhatsApp, Facebook) uma página pronta com título, foto, texto e dados schema.org, por `/api/v1/botecos/og/...`. O sitemap sai de `/sitemap.xml`. Painel, área do jurado e certificados ficam fora da busca. A análise de visitas usa as integrações de marketing do ecossistema, só com consentimento.

## Para publicar

Siga a seção Botecos em `docs/CHECKLIST_VPS.md`.

## Testes

`php artisan test --filter=Botecos` (fluxo completo, permissões, integridade das fichas, todas as rotas) e `php scripts/botecos-selftest.php` (notas, desempates e horários).
