# TV da Quebrada

Plataforma de programação de TV da comunidade: canais, programas para ver quando quiser, grade com horários e transmissões ao vivo. Endereço: `tv.daquebrada.app.br`. Código: `tv-web/` (site), `App\Domains\Tv` (regras), tabelas `tv_*` (migração 000086) e `/admin/tv` (painel da equipe). Decisão: ADR-103.

Visual próprio, pensado para televisão: fundo escuro, amarelo só para o que está em foco, e as seis barras de cor da marca, uma para cada canal.

## Quem usa o quê

| Pessoa | Onde | O que faz |
|---|---|---|
| Visitante | site, sem login | canais, programas, programação, ao vivo, pesquisa, compartilhar, denunciar e pedir remoção |
| Pessoa com conta | `/minha-tv` | lista para ver depois e continuar de onde parou, em qualquer aparelho (sem conta também funciona, mas fica só naquele aparelho) |
| Colaborador | `/admin/tv` | cadastra os próprios programas e envia para aprovação |
| Editor | `/admin/tv` | todos os programas, a grade e a audiência |
| Moderador da plataforma | `/admin/tv` | só denúncias e pedidos de remoção |
| Superadministrador | `/admin/tv` | tudo: transmissões, canais, banners, início, equipe, configurações e auditoria |

Três regras se ligam e desligam em Configurações: colaborador precisa de aprovação (ligada), editor pode publicar (ligada) e editor também aprova colaborador (desligada). O papel é dado na aba Equipe, pelo e-mail de quem já entrou uma vez.

## O site

- **Início:** banners grandes e fileiras de programas. A ordem, os títulos e o que cada fileira mostra são do painel. Fileira vazia não aparece. Sem banner no ar, fica a abertura "TV da Quebrada, a televisão da nossa comunidade".
- **Canal** (`/cultura`, `/turismo`…): programas com filtro por categoria. O menu é a lista de canais do painel.
- **Programa** (`/programa/nome`): vídeo, descrição, pessoas, temporadas e episódios, próximas exibições e parecidos. O programa de 18 anos pede confirmação antes de tocar.
- **Programação:** hoje, amanhã, semana, dia anterior e seguinte, com filtro por canal. Horário de Brasília por padrão.
- **Controle remoto e teclado:** as setas andam pela tela, Enter abre, Voltar ou Esc volta para o mesmo cartão e a mesma rolagem. No vídeo: Enter ou espaço pausa, setas avançam 10 segundos, M tira o som, F abre em tela cheia.
- Em telas grandes o texto e os ícones crescem, porque a pessoa está longe.

## O que quer dizer cada aviso

| Aviso | Significado |
|---|---|
| **Ao vivo** | transmissão ligada pela equipe **e com sinal na fonte** |
| **Próxima transmissão** / **Programado** | tem dia e hora, ainda não começou |
| **No ar agora** | o programa gravado que está na grade neste horário; dá para acompanhar do ponto em que a TV está |
| **Encerrado** | já passou |

A cada minuto o servidor confere a fonte (`tv:signal`). Três falhas seguidas tiram o selo e o player. No YouTube, a conferência usa a API de dados com `YOUTUBE_API_KEY`. Sem a chave o sistema não tem como saber do sinal: vale a confirmação de quem pôs no ar, e a transmissão para no horário de término (ou após 6 horas, se não houver horário).

## Fontes de vídeo

| Fonte | Como entra |
|---|---|
| YouTube (vídeo ou ao vivo) | cola-se o link; guarda-se só o código do vídeo. O player oficial, no modo sem cookies, só carrega depois do toque em Assistir |
| MP4 | link `https` de um domínio liberado em Configurações |
| HLS (`.m3u8`) | link `https` de um domínio liberado; troca de qualidade quando a lista oferece |

- **O servidor nunca guarda nem retransmite vídeo.** O arquivo vai direto da fonte para quem assiste. Por isso não há envio de MP4 pelo painel: o arquivo fica em um serviço de vídeo ou armazenamento próprio.
- HLS e MP4 em outro domínio: a fonte precisa permitir acesso de outros sites (CORS).
- Ninguém cola HTML ou código. Só endereço, conferido no servidor.

## Direito de exibição

Todo programa só é publicado com responsável e base da autorização (produção própria, autorizado, licença ou domínio público). Poder incorporar um vídeo do YouTube não é autorização. Se a autorização tem prazo, o vídeo sai do ar sozinho no fim dele. O pedido de remoção chega na aba Denúncias, com o que foi declarado no cadastro.

## Audiência e privacidade

- Reprodução é o vídeo que começou. Visualização é 30 segundos assistidos, ou metade de um vídeo curto. O tempo é medido pelo relógio do servidor, e recarregar a página não conta de novo.
- Guardam-se só somas por dia, por programa e tipo de aparelho. Sem IP, sem identificação de quem assistiu.
- Histórico e lista só vão para o servidor quando a pessoa entra na conta, com botão para apagar. Texto e contato de denúncia ficam criptografados. O pedido de exclusão da conta leva os dois junto.
- Imagens viram WebP sem EXIF.

## Publicidade

Usa o módulo de anúncios que já existe, no espaço `tv_banner` ("TV: banner patrocinado"), sempre identificado. Programa com patrocinador mostra "Patrocinado por". Nada é cobrado pela TV.

## Para publicar

Passos em `docs/CHECKLIST_VPS.md`. Resumo: `TV_FRONTEND_URL`, migração 000086, semeadores de papéis e de anúncios, build do `tv-web`, bloco do Nginx e domínio no certificado.

## Para programar

- Motores puros em `Engine/{Source,Guide,Audience}`; caso novo entra em `tests/Tv/engine_cases.php` (`php scripts/tv-selftest.php`).
- Tela nova de primeiro nível no site entra em `TvCatalog::RESERVED` e na lista do Nginx, para nenhum canal pegar o mesmo endereço.
- Permissão da equipe em `TvCatalog::PERMS`; publicação e aprovação em `TvAccess`.
- Player: `tv-web/src/player/engines.ts` (YouTube e arquivo) e `Player.tsx` (controles). Setas: `tv-web/src/app/remote.ts`.

## Ainda não testado ou não incluído

- Player e transmissão reais do YouTube, e a conferência com a chave da API: no ambiente de programação o YouTube é bloqueado e foi usado um player simulado.
- Fonte HLS e MP4 reais de terceiros, televisores e controles remotos físicos, iPhone e iPad de verdade.
- Envio de arquivo de vídeo pelo painel, comentários e cobrança: não fazem parte desta etapa. O app para Roku está em `docs/TV_ROKU.md`.
