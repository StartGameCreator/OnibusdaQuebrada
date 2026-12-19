# Cultura da Quebrada

Rede social da cultura independente do DF e Entorno, em `cultura.daquebrada.app.br`. Reúne bandas, músicos, cantores, compositores, DJs, MCs, produtores, coletivos, artesãos, artistas plásticos, grafiteiros, fotógrafos, dança, poesia/slam e teatro/circo. O site fica em `cultura-web/`, usa a mesma API e o layout da Daquebrada.

> **Situação.** Nada foi executado. Não houve `composer`, `npm`, migração ou testes. Foram feitas só verificações locais: sintaxe (`php -l`), tipos (`tsc` sem dependências) e imports. As regras de links e players foram testadas num script isolado.

## Quem pode o quê

| | Visitante | Participante 16–17 | Participante 18+ |
|---|---|---|---|
| Ver perfis, agenda, grupos abertos e publicações | ✓ | ✓ | ✓ |
| Seguir, curtir, comentar, entrar em grupos, publicar | | ✓ | ✓ |
| Perfil de artista com links e player | | ✓ | ✓ |
| Mostrar cachê e receber pedido de show | | | ✓ |
| Pedir orçamento de show | | | ✓ |
| Montar projeto de edital e pedir assessoria | | | ✓ |

A idade é por faixa declarada (16–17 ou 18+), sem data de nascimento. A faixa só pode subir.

## Busca por perfil cultural e lugar

O catálogo (`/artistas`) filtra em cascata: **Segmento cultural › Atuação › Estado › Cidade › Região**. Por exemplo: Música › Músico(a) › Goiás › Valparaíso de Goiás, ou Artes Visuais › Artista plástico(a) › Distrito Federal › Brasília › Ceilândia.

- **Segmento cultural:** usa os valores da lista "Segmento cultural da atividade" do padrão de dados da Política Nacional Aldir Blanc (MinC/SNIIC), com a mesma redação. A lista vai de Arquitetura, Design, Moda e Serviços Criativos até Teatro, passando por Artesanato, Capoeira, Culturas Indígenas, Culturas Tradicionais de Matriz Africana, Hip-Hop, Patrimônio Cultural Imaterial e Áreas Técnicas da Cultura.
- **Atuação:** cerca de 50 ocupações (músico, artesão, artista plástico, mestre de cultura popular, quadrilha junina, produtor cultural, técnico de som…), agrupadas pelos segmentos. Essa lista é da Daquebrada; o padrão de dados da PNAB não traz lista fixa de ocupações.
- **No perfil:** o agente escolhe a atuação principal e até 4 segmentos (o primeiro é o principal) e 4 atuações extras. A busca encontra a pessoa por qualquer um deles.
- **Contagens:** cada lista mostra só opções com perfis e a quantidade, já considerando as outras escolhas (`GET /cultura/artists/facets`). Trocar uma etapa limpa as que dependem dela. Os filtros ficam no endereço da página, que pode ser compartilhado.
- **Estados e cidades (IBGE):** a lista vem da API oficial de Localidades do IBGE, importada pelo comando `php artisan geo:ibge` (27 UFs com região e todos os municípios com o código de 7 dígitos). O filtro mostra todos os estados e, escolhido o estado, todas as cidades dele (com busca sem acento); quem tem perfis aparece primeiro, com a quantidade. Perfil, cadastro na rede, show e pedido de orçamento usam o mesmo seletor Estado › Cidade (`GET /geo/states` e `GET /geo/states/{UF}/municipalities?q=`). Enquanto o importador não rodar, só aparecem o DF (com as RAs) e o Entorno que já estão no banco.
- **Agenda de shows:** também filtra por segmento, estado e cidade.
- **Projetos de incentivo:** a área usa os mesmos segmentos.

## Currículo do perfil (estilo LinkedIn)

O perfil público mostra, além do "Sobre", do player e do mural:

- **Destaques** no topo: quantos prêmios, editais conquistados, diplomas, certificados e atividades.
- **Trajetória:** linha do tempo de atividades (show, turnê, exposição, festival, projeto, oficina dada, residência, gravação, publicação, produção/curadoria, trabalho/cargo, grupo/coletivo, ação social), com função, onde/com quem, cidade (IBGE), período no formato "mar 2019 – atual · 5 anos e 9 meses", descrição e link. As atuais vêm primeiro.
- **Formação acadêmica** (diplomas com nível), **Cursos e certificados**, **Prêmios e reconhecimentos** (inclui títulos como Mestre da Cultura) e **Editais e fomentos conquistados**, cada item com instituição, data, colocação ou carga horária, código de validação, link do comprovante e foto do documento (ampliável).
- **Selo "Conferido pela equipe"**: os itens são informados pelo agente; moderação ou assessoria marcam como conferido (Administração → Cultura: moderação → Perfis → Formação e prêmios) depois de ver a foto, o código na instituição ou o link oficial. Se o agente mudar título, instituição, ano, nível, código ou link de um item conferido, o selo sai.
- **Links** de comprovante e de atividade: só sites oficiais (`gov.br`, `edu.br`, `leg.br`, `jus.br`, `mp.br`, `def.br`, `ebc.com.br`), domínios extras que a equipe incluir em `CULTURA_RESUME_EXTRA_HOSTS` (ex.: universidades com domínio próprio, como `unb.br`) ou as plataformas da lista fechada. Para outros sites, use o código de validação ou a foto. Links soltos nos textos são recusados.
- **Foto do documento** passa pelo mesmo WebP sem metadados; o painel avisa para cobrir CPF, RG, endereço e assinatura, porque a foto fica pública.
- Editor em **Painel → Currículo** (`/painel/curriculo`), com ordem ajustável e prévia de como fica no perfil. Limites: 80 itens de formação/prêmios e 120 atividades.

## Compartilhamento (Open Graph para Facebook e WhatsApp)

- Quando alguém cola o link do perfil (`/@nome`), de uma publicação (`/post/123`) ou de um grupo (`/grupos/nome`) no WhatsApp, Facebook, LinkedIn, X ou Telegram, o Nginx reconhece o robô da rede e entrega uma página só com as metatags (`/api/v1/cultura/og/…`); as pessoas continuam indo para o app.
- **Perfil:** cartão próprio em **JPEG 1200×630** (proporção da prévia grande do Facebook e do WhatsApp), com foto em círculo (ou iniciais), segmento, nome, atuação e gêneros, cidade/RA, selo de verificado e os destaques (Aceita show, prêmios, editais, diplomas, certificados, atividades), mais o endereço do perfil. Fica perto de 80 KB (o WhatsApp pode ignorar imagem grande). O nome do arquivo muda quando o perfil muda, para a rede buscar a imagem nova; a versão antiga é apagada.
- **Publicação:** primeira foto convertida para JPEG (as redes nem sempre leem WebP); sem foto, o cartão do perfil. **Grupo:** imagem do grupo em JPEG ou a imagem padrão do site.
- **Metatags:** `og:type` (profile/article/website), `og:title` (até 70), `og:description` (até 155, com chamada, cidade e destaques), `og:url` canônica, `og:image` + `secure_url`, `type`, `width`, `height` e `alt`, `og:locale` pt_BR, `twitter:card` summary_large_image e `fb:app_id` se configurado (`CULTURA_FACEBOOK_APP_ID`, opcional).
- **Botões no perfil:** WhatsApp, Facebook, copiar link e o menu de compartilhar do celular.
- Fonte dos cartões: Inter (SIL Open Font License), em `backend/resources/fonts` com a licença.

## Notícias da cultura (RSS de sites oficiais)

Página `/noticias` no site, com bloco na página inicial: editais, leis de incentivo, programas e ações culturais publicados por órgãos públicos.

- **Cadastro pelo painel** (Administração → Cultura: notícias (RSS), `/admin/cultura/noticias`): moderadores, assessores de cultura, editores do portal de notícias e o superadmin. Cada fonte tem nome, endereço do feed (RSS 2.0, RSS 1.0 ou Atom), site, esfera (federal, estadual, municipal, outro), UF e município, segmento opcional, palavras para incluir ou descartar e intervalo de leitura (mínimo 30 min).
- **Testar antes de salvar:** o botão "Testar" lê o feed sem gravar e mostra quais itens entrariam com os filtros. Ao salvar, a primeira leitura já acontece.
- **Só sites oficiais:** https, domínios terminados em `gov.br`, `leg.br`, `jus.br`, `mp.br`, `def.br` e `ebc.com.br` (EBC/Agência Brasil). A lista fica em `CULTURA_NEWS_ALLOWED_SUFFIXES`. O link de cada notícia também precisa ser desses domínios.
- **Segurança da coleta:** sem IP no endereço nem porta própria; o DNS é conferido (nada de rede interna) e fixado na conexão; cada redirecionamento é conferido de novo (até 3); limite de 3 MB e 20 s; XML com DOCTYPE/ENTITY é recusado.
- **O que fica guardado:** título, resumo de até 400 caracteres em texto puro, categorias, data e link. A matéria completa não é copiada; o botão "Ler no site da fonte" leva ao órgão (passa por `/cultura/news/{id}/go`, que conta o clique). Sem imagens do site de origem.
- **Leitura automática:** `cultura:news` a cada 15 minutos; cada fonte respeita o próprio intervalo e usa ETag/Last-Modified. Em erro, a espera dobra (até 24 h). Depois de 20 erros seguidos, a fonte é pausada e aparece no painel com o motivo; ligar de novo zera a contagem.
- **Moderação:** ocultar e mostrar cada notícia, com motivo; tudo na auditoria. Itens com mais de 365 dias são apagados (`cultura:news --prune`, todo dia às 04:50).
- **Filtros no site:** busca, esfera, estado (mostra as fontes daquele estado e as federais) e fonte. A página lista "De onde vêm as notícias".
- **Sugestão conferida:** o painel oferece o feed "Cultura e Esporte" do gov.br (`https://www.gov.br/pt-br/noticias/cultura-artes-historia-e-esportes/RSS`, listado na página oficial de RSS do gov.br), já com palavras de esporte para descartar. Não entra sozinho: a equipe testa e salva.
- **Palavras-filtro** casam o começo da palavra, sem acento e sem maiúscula: "edita" pega edital e editais.

## Mapa dos agentes culturais (painel)

Em **Administração → Cultura: mapa dos agentes** (`/admin/cultura/mapa`), moderadores, assessores de cultura, administradores regionais e o superadmin veem onde estão os fazedores de cultura.

- **Ponto só com autorização.** No perfil, a seção "Mapa da cultura" pede consentimento (LGPD) e deixa usar a localização do aparelho ou marcar no mapa. O ponto é gravado arredondado em 2 casas decimais (cerca de 1 km), nunca aparece no perfil público, na API pública nem na planilha, e some quando a pessoa desmarca.
- **Sem ponto, entra pela cidade.** Quem não autorizou aparece numa bolha no centro do município, calculado a partir da malha municipal do IBGE (`geo:ibge --centroids`).
- **Mapa:** pontos agrupados (cluster) e coloridos por família de segmentos (7 famílias com cor fixa, mais "outros"), bolhas por município, legenda em texto e dica ao passar o mouse.
- **Filtros:** segmento, atuação, estado, cidade (IBGE), aceita show, verificados.
- **Indicadores:** total, com ponto, só pela cidade, aceitam show, verificados, novos em 30 dias, 16–17 anos, estados com agentes; tabelas por segmento, por estado e top 30 municípios (com código IBGE).
- **Planilha CSV** (`GET /admin/cultura/map.csv`): nome, atuações, segmentos, município, UF, código IBGE, RA, aceita show, verificado, seguidores, data e link do perfil. **Sem telefone, e-mail nem coordenada.**
- Cada consulta e exportação fica na auditoria (`cultura.map_viewed`, `cultura.map_exported`).

## Perfil do artista

O endereço do perfil é `/@nome`. O perfil tem:

- foto e capa (WebP);
- linguagem, frase de apresentação, história e gêneros/técnicas (lista fechada);
- formação (banda, coletivo, dança, teatro);
- "na ativa desde", cidade e RA;
- **links sem limite prático** (até 20), escolhidos de uma lista fechada de plataformas:
  - redes: Instagram, TikTok, Facebook, X, Threads, Kwai;
  - vídeo: YouTube, Vimeo;
  - música: Spotify, Deezer, Apple Music, YouTube Music, SoundCloud, Bandcamp, Amazon Music, Tidal, Audiomack;
  - portfólio: Behance;
  - site próprio.

O domínio de cada link é conferido. Endereços como `instagram.com.golpe.com` e IPs são recusados.

**Player:** o servidor monta o player oficial do YouTube (modo sem cookies), Spotify, SoundCloud, Deezer e Vimeo. Na página, ele só carrega quando a pessoa toca. Assim nenhum dado vai para essas plataformas antes do clique, e quem está no 4G economiza internet. O Nginx limita os iframes a esses domínios (`frame-src`).

**Cachê:** só para quem se apresenta e tem 18 anos ou mais. Aparece como "a partir de R$ X" (com "até" opcional e o que inclui) e é **sempre o valor informado pelo artista**. Sem valor, aparece "cachê sob consulta". A Daquebrada não cobra comissão.

## Rede social

- **Feed** ("Quem eu sigo"): publicações dos artistas seguidos e dos grupos de que a pessoa participa. A aba **Descobrir** mostra tudo que é público, com filtros de Lançamentos e Obras.
- **Publicação:**
  - tipos recado, obra/trabalho e lançamento;
  - até 6 imagens com descrição (acessibilidade);
  - um link de plataforma, que vira player;
  - no texto só valem links da lista;
  - quem segue o artista recebe um aviso em tempo real.
- **Curtir, comentar, compartilhar e denunciar.** Quem publicou pode apagar comentários e fechar os comentários.
- **Mensagens:** o botão "Mensagem" envia um convite de conexão pelo Messenger da Daquebrada, que já existe e mantém as regras de lá.
- **Grupos:**
  - **aberto**: qualquer um vê e entra;
  - **fechado**: a entrada é aprovada e as publicações só aparecem para quem participa.
  - Quem cria o grupo modera: aceita e recusa pedidos, apaga publicações, remove participantes, nomeia moderadores e passa a coordenação.
  - Cada grupo pode ter regras próprias, além das regras da rede.
- **Agenda de shows:**
  - o artista divulga com data, lugar, mapa, grátis ou ingresso (link https);
  - o público marca "vou";
  - se mudar data ou lugar, ou se o show for cancelado, quem vai recebe aviso.
- **Bloqueios** do ecossistema (`user_blocks`) valem aqui: quem bloqueou não vê publicações e comentários da outra pessoa.

## Contratação (pedido de orçamento)

O contratante informa:

- tipo de evento, data, cidade e local;
- público e duração;
- quanto pode pagar;
- mensagem e contato (WhatsApp ou e-mail).

O contato fica criptografado e **só o artista vê**. O artista responde de três formas: "Topo / proposta" (com valor), "Só responder" ou "Recusar". Quem pediu acompanha em "Pedidos que fiz" e pode cancelar.

## Moderação

- **Denúncia** de perfil, publicação, comentário, grupo ou show. O sistema guarda uma cópia do conteúdo no momento da denúncia.
- **Painel em Administração → Cultura: moderação:**
  - ocultar conteúdo, suspender perfil ou grupo, ou marcar como improcedente (resolve todas as denúncias do mesmo conteúdo);
  - suspender ou reativar a conta na rede;
  - verificar perfil (selo);
  - reativar conteúdo.
- Toda decisão vai para a auditoria.

## Incentivo à cultura e assessoria

**Guia (`/incentivo`):**

- **PNAB:** Lei 14.399/2022, repasses contínuos que viram editais no DF e nos municípios.
- **FAC-DF:** editais da Secretaria de Cultura do DF; exige o cadastro pedido no edital, o CEAC no caso do FAC.
- **LIC-DF:** incentivo fiscal previsto na Lei Orgânica da Cultura do DF (LC 934/2017).
- **Lei Rouanet:** Lei 8.313/1991.
- **Editais municipais e privados.**

O guia avisa que vale sempre o edital vigente e que ninguém pode garantir aprovação.

**Ferramenta do projeto** (só 18+). Abas:

1. **Dados:** lei ou programa, área, edital, prazo, início e duração.
2. **Textos:** resumo, objetivos, justificativa, público, acessibilidade, democratização/contrapartida e divulgação.
3. **Orçamento:** itens por categoria com quantidade e valor; total e percentual por categoria.
4. **Cronograma:** etapas por mês, com gráfico.
5. **Equipe:** pessoas, funções e mini currículo.
6. **Documentos:** checklist de apoio.
7. **Assessoria:** pedido, acompanhamento e conversa com a equipe.

A ferramenta mostra o que falta preencher e tem versão para imprimir/PDF.

**Assessoria:**

- O artista escolhe um plano ou pede orçamento e aceita os termos: sem garantia de aprovação e valor combinado antes.
- A equipe (papel novo **`culture_advisor`**) assume o projeto, define a etapa e informa o orçamento do serviço:
  - diagnóstico;
  - escrita;
  - orçamento e cronograma;
  - documentos;
  - revisão;
  - inscrição;
  - execução;
  - prestação de contas.
- A equipe troca mensagens com o artista; as **notas internas** o artista não vê.
- Os **planos** (nome, descrição, preço ou "sob consulta") são cadastrados pelo gestor comercial no painel. **Nenhum preço vem no código.**

## Configuração

| Variável | Padrão | Uso |
|---|---|---|
| `CULTURA_FRONTEND_URL` | `http://127.0.0.1:5179` | CORS, retorno do login Google (`?app=cultura`), links |
| `CULTURA_POSTS_PER_HOUR` | 12 | publicações por hora por pessoa |
| `CULTURA_BOOKINGS_PER_DAY` | 10 | pedidos de show por dia por pessoa |

As imagens usam o mesmo disco e qualidade do Imóveis e a fila `media`. A presença no Messenger aparece como "na Cultura da Quebrada".

## Para colocar no ar

1. Confirme o domínio e crie o DNS. Inclua o nome no certificado (`certbot` no Nginx).
2. Defina `CULTURA_FRONTEND_URL`.
3. Rode `php artisan migrate` (migrações 000030 a 000032), depois `php artisan geo:ibge --centroids` para trazer estados e municípios do IBGE com o centro de cada um (municípios novos entram inativos para o Ônibus e os portais; a Cultura usa todos). Precisa de acesso de saída a `servicodados.ibge.gov.br`.
   Rode também `php artisan db:seed --class=RolesAndPermissionsSeeder` (papel `culture_advisor`). Dê o papel às pessoas da assessoria.
4. Em `cultura-web/`, rode `npm install` e `npm run build`.
5. No painel, cadastre os planos de assessoria (Administração → Cultura: assessoria) e as fontes de notícias (Administração → Cultura: notícias (RSS)), testando cada feed antes de salvar. O servidor precisa de saída https para os sites das fontes e o agendador (`schedule:run`) ligado.
6. Peça ao jurídico para revisar os termos da rede, a privacidade e o contrato da assessoria.
7. Rode `php artisan test --filter='CulturaTest|IbgeImportTest|CulturaNewsTest|CulturaResumeTest'`.
8. Teste a prévia no Depurador de Compartilhamento do Facebook (developers.facebook.com/tools/debug) com um perfil real e mande o link num grupo de teste do WhatsApp. O disco de fotos precisa gerar URL https pública (o `og:image` usa a URL do disco).
