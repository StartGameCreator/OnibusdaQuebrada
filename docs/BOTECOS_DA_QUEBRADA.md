# Botecos da Quebrada

Guia de bares, restaurantes e lanches da quebrada, com o concurso gastronômico **Comida de Boteco's da Quebrada**. Endereço: `botecos.daquebrada.app.br`. Código: `botecos-web/` (site, painel do lojista e área do jurado), `App\Domains\Botecos` (regras), tabelas `bt_*` (migrações 000083 e 000084) e `/admin/botecos` (equipe). Decisões: ADR-100 e ADR-101.

Visual: o padrão do ecossistema (amarelo `#FFD500`, preto `#171717`, cinza claro, fonte do sistema), com a barra amarela, o menu lateral e o mosaico iguais aos do Gambiras. A marca é a caneca de chopp no quadrado amarelo; a imagem de compartilhamento sai de `scripts/generate-og-images.py`.

## Quem usa o quê

| Pessoa | Onde | O que faz |
|---|---|---|
| Visitante | site público, sem login | busca por prato, lugar ou bairro, categorias, "perto de mim", mapa, página do estabelecimento, concurso |
| Lojista | `/cadastrar` e `/painel` (conta Google do ecossistema) | dados, ponto no mapa, horário, fotos, cardápio, números da página, inscrição no concurso, prêmios e selos |
| Jurado | `/jurado` (conta Google do e-mail convidado) | aceita o convite, vê as visitas e envia a ficha pelo celular |
| Equipe | `/admin/botecos` e `/admin/botecos/concurso` | aprovação, listas, patrocinadores, planos, edições, jurados, visitas, notas, resultado, prêmios e relatórios |

Papéis da equipe (além do superadministrador): **Administrador do Botecos** faz tudo; **Moderador** cuida só dos cadastros e fotos; **Comercial** cuida de patrocinadores, planos, destaques e relatórios. As notas só aparecem para quem organiza o concurso. O **Coordenador municipal** cuida de uma cidade (veja abaixo).

## Cidades

O guia segue Estado → Município → Bairro → Estabelecimento, e nenhum cadastro é enviado sem cidade e bairro. Começa com Luziânia (`/luziania`), Cidade Ocidental (`/cidade-ocidental`), Valparaíso de Goiás (`/valparaiso-de-goias`) e Novo Gama (`/novo-gama`). A página da cidade mostra categorias, bairros, destaques, lugares, mapa, participantes do concurso, notícias da editoria Gastronomia e agenda. Seção sem conteúdo não aparece.

- **Cidade nova:** `/admin/botecos`, aba Cidades e coordenadores, Nova cidade. Ela ganha página, entrada no início e lugar no sitemap, sem mexer no código.
- **Cidade desligada:** sai do menu e não recebe cadastro novo; os lugares publicados continuam na busca.
- **Bairro fora da lista:** o lojista escreve o nome e, quando a equipe aprova, ele entra na lista oficial. Confira a grafia antes de aprovar.

### Coordenador municipal

A pessoa entra uma vez com o Google e a equipe dá o acesso pelo e-mail, escolhendo a cidade. Na própria cidade, pode aprovar e acompanhar cadastros, organizar as visitas dos jurados, ver os indicadores e escrever reportagens e eventos, que passam pela revisão da redação e do Eventos. Não aprova o próprio estabelecimento, não vê notas e não muda regras, inscrições, resultado ou prêmios.

### Concurso na região

A edição vale para todas as cidades ligadas, ou só para as marcadas. A ficha, os pesos e o desempate são os mesmos em todas. O público vê a classificação da região, de cada município e os destaques por categoria. Prêmio "de cada município" é marcado na aba Prêmios, se o regulamento previr, e entregue ao primeiro colocado de cada cidade.

### Indicadores

Por município: lugares, bairros, cadastros em análise, participantes, visitas de jurados, avaliações, visualizações, cliques no WhatsApp e rotas, mais os lugares mais acessados e a planilha. As visualizações contam uma vez por pessoa a cada 30 minutos.

## Caminho completo

1. O lojista preenche o cadastro e envia. Falta algo obrigatório: a tela diz o quê.
2. A equipe aprova, ou pede ajuste com o motivo.
3. O estabelecimento aparece na página da cidade, na busca, no mapa e no sitemap, com página própria em `/estabelecimento/nome-do-boteco`.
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
