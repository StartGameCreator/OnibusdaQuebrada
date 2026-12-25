# Carangos da Quebrada

Portal de compra e venda de **carros, motos, caminhões e utilitários** do DF e Entorno, em `carangos.daquebrada.app.br`. O frontend fica em `carangos-web/`, usa a mesma API e segue o layout da Daquebrada.

> **Domínio.** O pedido citou `carangos.daquebrada.com.br`. Para seguir os outros sites, a estrutura usa `carangos.daquebrada.app.br`. Se o domínio for outro, troque `CARANGOS_FRONTEND_URL` e o `server_name` do Nginx.

> **Situação.** Nada foi executado. Não houve `composer`, `npm`, migração ou testes. Só foram feitas verificações locais de sintaxe (`php -l`), tipos (`tsc` sem dependências), imports e a validação das regras de conteúdo num teste isolado.

## O que tem (inspirado nos grandes portais de veículos)

- **Busca completa:**
  - por marca, modelo, ano, preço, quilometragem, câmbio, combustível, carroceria, cor, itens e cidade/RA;
  - filtros de revenda ou particular, aceita troca e facilita financiamento;
  - os filtros ficam na URL (link compartilhável), com contagens por marca e por tipo;
  - ordenação por relevância, data, preço, km ou ano.
- **Capa:**
  - busca rápida com abas Carros e Motos;
  - atalhos para as marcas mais buscadas, por carroceria e por faixa de preço;
  - vitrines de destaques, recém-chegados, motos e mais em conta;
  - lista de revendas e chamada para vender.
- **Página do veículo:**
  - galeria e ficha técnica;
  - itens e histórico (com avisos claros para leilão, sinistro e alienação);
  - descrição e, quando o anunciante escolheu a versão, o valor de referência da FIPE com a diferença em %;
  - área aproximada (só para particular), terminal de ônibus validado para o primeiro encontro e simulador de financiamento;
  - contato, denúncia e veículos parecidos.
- **Contato:**
  - **WhatsApp sem expor o número**: o link é gerado só no clique, com a mensagem pronta;
  - formulário com **proposta de valor**, **veículo na troca** e **quero financiar**;
  - os contatos chegam no painel em tempo real, pelo mesmo evento do Messenger.
- **Comparar** até 3 veículos lado a lado. A lista fica só no navegador.
- **Revendas:**
  - CNPJ validado no dígito e **conferido pela moderação**;
  - depois disso a loja ganha selo, página própria com estoque, endereço e horário, 0 km e limite maior de anúncios.
- **Painel do anunciante:** cadastro, veículos (rascunho, publicar, pausar, renovar, vendi, apagar), fotos e contatos recebidos.
- **Tabela FIPE:** página de consulta. Preço por marca, modelo e ano, com o mês de referência (ver abaixo).
- **Simulador de financiamento** pela Tabela Price, calculado no navegador.
- **Páginas de ajuda:** compra segura (checklist, golpe do intermediário, vistoria cautelar), regras e privacidade.

## Regras de conteúdo e segurança

- **Quem pode anunciar:** só maiores de 18 anos, por declaração. Particular pode ter até 5 veículos ativos. Revenda conferida tem limite configurável.
- **Proibido:** veículo sem documento, clonado ("dublê"), roubado, ou com chassi/motor adulterado. Esses anúncios são recusados com explicação.
- **Histórico:**
  - se o texto falar em leilão ou sinistro, o item correspondente precisa estar marcado no histórico;
  - frases como "não é de leilão" e "sem sinistro" não disparam essa regra;
  - a página sempre informa que o histórico é **declarado pelo anunciante**.
- **Análise antes de ir ao ar** (o anúncio vai para a fila da moderação) quando há:
  - primeiro anúncio da conta;
  - frases típicas de golpe (Pix antecipado, "estou viajando", intermediário…);
  - telefone ou link no texto;
  - preço abaixo de 60% da **mediana de anúncios parecidos no próprio portal** (mesma marca, modelo e ano ±1, com pelo menos 5 anúncios). Não é dado oficial, serve só como alarme;
  - conta nova com preço abaixo de 80% dessa mediana;
  - **mesma placa** anunciada por outra pessoa.
- **Placa:**
  - fica criptografada, com um hash HMAC para achar duplicados;
  - a página mostra **só o último número**;
  - só o dono vê a placa completa no painel.
- **Fotos e localização:**
  - mínimo de 3 fotos para publicar e até 20;
  - as fotos viram WebP 400/800/1600, sem metadados nem GPS;
  - a localização de particular é arredondada e aparece como área de ~800 m;
  - revenda mostra o endereço da loja.
- **Destaque:** o prazo é definido no painel. **Valores comerciais ficam no banco, nunca no código.**

## Tabela FIPE

A FIPE não tem API oficial. `FipeClient` usa a **Fipe API v2** (`https://fipe.parallelum.com.br/api/v2`), serviço de terceiros, testada com dados reais em 24/12/2026.

- **Onde aparece:** página `/tabela-fipe`; no formulário do anúncio, a pessoa escolhe marca, modelo, versão e ano-modelo nas listas e o anúncio guarda `fipe_code` + `fipe_year` (ano e combustível, ex.: `2020-5`; `32000-5` é 0 km); na página do veículo, o valor do mês e a diferença em %.
- **Modelos por lista:** a FIPE lista versões ("COMPASS LIMITED 2.0 4x2 Flex"), não modelos. `Support/VehicleModels` separa em modelo ("Compass") e versão, e liga a marca do portal à da FIPE. `GET /carangos/models?brand=jeep&type=car` devolve a lista com o número de anúncios (`versions=1` traz as versões). Modelo com nome de duas palavras que saiu cortado: incluir em `PHRASES` e no `VehicleModelsTest`. FIPE desligada ou sem resposta: a busca lista só os modelos anunciados e o anúncio aceita digitar.
- **Cartões, comparador e painel do vendedor:** mostram o valor FIPE do mês e quanto o preço está acima ou abaixo. O valor fica guardado no anúncio (`fipe_price_cents`, `fipe_month`): a busca nunca consulta o provedor. É gravado ao salvar o anúncio, e o agendador (`carangos:fipe`, de hora em hora) troca quando sai a tabela do mês. Anúncio sem versão escolhida não mostra FIPE.
- **Mês de referência:** o provedor guarda cada endereço por até 24 dias. Por isso todo pedido leva `reference=<código do mês>` e a lista de meses leva o dia (`d=AAAAMMDD`). Não tirar isso: o preço do mês passado passaria por atual.
- **Cache próprio:** a resposta vale até sair a referência seguinte (conferida a cada 6 horas).
- **Limites do provedor:** 500 consultas por dia sem token, 1.000 com o token gratuito (fipe.api.br). O teto próprio (`FIPE_DAILY_LIMIT`) para antes: 480 ou 950.
- **Falha:** as consultas param por 2 minutos (30 se o provedor avisar excesso) e vale a última resposta guardada, que mostra o próprio mês de referência. Sem nada guardado, o site não mostra valor. Nenhum preço é inventado.
- **Dúvida de combustível:** anúncio só com o código e mais de um combustível no ano usa o combustível declarado; se ainda houver dúvida, não mostra valor.
- **Fora do escopo:** consulta por placa (o provedor trata como experimental e a placa é dado sensível aqui) e histórico de preços.
- **Desligar:** `FIPE_ENABLED=false`.

## Financiamento

O simulador **não sugere taxa de juros**: quem simula informa a taxa que o banco ofereceu. A página explica que é só uma estimativa e que não inclui IOF, tarifas e seguros (comparar pelo CET).

## Configuração

| Variável | Padrão | Uso |
|---|---|---|
| `CARANGOS_FRONTEND_URL` | `http://127.0.0.1:5178` | CORS, retorno do login Google (`?app=carangos`), links |
| `CARANGOS_LISTING_DAYS` | 60 | dias no ar (renovável a partir de 7 dias antes) |
| `CARANGOS_LISTINGS_PER_DAY` | 10 | anúncios criados por dia por conta |
| `CARANGOS_ACTIVE_PRIVATE` / `CARANGOS_ACTIVE_DEALER` | 5 / 300 | veículos ativos |
| `FIPE_ENABLED` | true | liga ou desliga a Tabela FIPE |
| `FIPE_API_URL` / `FIPE_API_TOKEN` | vazio (usa a Fipe API v2, sem token) | provedor e token gratuito, se precisar de mais consultas |
| `FIPE_DAILY_LIMIT` | 480 sem token, 950 com token | teto diário de consultas ao provedor |

Fotos usam o mesmo disco e qualidade do Imóveis (`REALESTATE_PHOTO_DISK`, `REALESTATE_WEBP_QUALITY`) e a fila `media`. O agendador expira anúncios de hora em hora (`carangos:expire`).

## Rotas

- Públicas: `/api/v1/carangos/*`
- Do anunciante: `/api/v1/carangos/me/*`, com login
- Moderação: `/api/v1/admin/carangos/*`. Acesso para moderador, gestor comercial e superadmin.

A lista completa está em `docs/openapi.yaml`. No painel, a moderação fica em **Administração → Carangos: moderação**: revendas aguardando CNPJ, fila de análise com mediana e placa repetida, recusar com motivo, destaque, suspender anunciante e denúncias.

## Para colocar no ar

1. Confirme o domínio e crie o DNS. Inclua o nome no certificado: a linha do `certbot` está no Nginx.
2. Defina `CARANGOS_FRONTEND_URL` no backend.
3. Rode `php artisan migrate` (migração 000028) e `php artisan db:seed --class=CarangosSeeder` (marcas; revise a lista).
4. Em `carangos-web/`, rode `npm install` e `npm run build`. Configure `VITE_API_URL` e, se quiser, o mapa e o Reverb, como nos outros sites.
5. Para o primeiro encontro aparecer na página, valide os terminais no painel.
6. Defina quem confere CNPJ de revendas e modera a fila.
7. Peça ao jurídico para revisar as regras, a privacidade e a responsabilidade sobre o histórico declarado.
8. Rode `php artisan test --filter=CarangosTest`.

## Agenda dos Antigos (feed de eventos de carros antigos)

Em `/antigos`: encontros, exposições, passeios/comboios, feiras e concursos de carros e motos antigos.

- **Agenda** por data (próximos, este fim de semana, 30 dias, já aconteceram), agrupada por mês, com filtros de cidade, tema (Fusca/VW a ar, Opala, americanos, motos…), tipo e "só grátis". Aba **Novidades**: eventos recém-divulgados e posts dos organizadores, do mais novo para o mais antigo.
- **Página do evento:** cartaz/fotos, data, lugar com mapa e "Como chegar", entrada, se aceita expositores, organizador com link oficial, linha do tempo de novidades, **Vou** (e "vou levar meu antigo para expor"), **Salvar na agenda** (.ics), compartilhar (com prévia Open Graph) e denúncia.
- **Divulgar** (`/antigos/divulgar`, com login): todo evento novo passa pela moderação. Depois de publicado, o organizador posta novidades; mudar data ou local vira aviso automático; mudar o texto volta para a moderação; cancelar mantém o evento visível com o aviso. Quem marcou "Vou" recebe tudo em tempo real (com o Reverb ligado).
- **Regras:** racha, "pega" e manobra em via pública são recusados (crime); link só no campo do perfil oficial (https). Até 5 eventos por dia por pessoa.
- **Onde mais aparece:** aba no topo do site, menu lateral, seção "Próximos encontros de antigos" na capa, "Meus eventos" no painel e moderação em Administração → Carangos.

## Fora do escopo

- **Peças e acessórios** vão no Gambiras da Quebrada (que agora aponta veículos para o Carangos).
- **Imóveis** vão no Imóveis da Quebrada.
- Ainda não existem:
  - chat próprio (o contato é por formulário e WhatsApp);
  - consulta automática de débitos ou de placa (depende de serviço contratado);
  - laudo cautelar integrado;
  - planos pagos para revendas.
