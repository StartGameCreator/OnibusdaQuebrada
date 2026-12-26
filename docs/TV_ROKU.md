# TV da Quebrada na Roku

App para televisores e aparelhos Roku (`tv-roku/`, ADR-104). Lê os mesmos programas, canais, grade e transmissões do painel `/admin/tv`: publicou no painel, aparece na televisão. Não precisa atualizar o app para trocar conteúdo.

## O que aparece no app

A Roku não tem player do YouTube para outros apps e proíbe mandar a pessoa para o app do YouTube. Por isso o app só mostra vídeo em **MP4 ou HLS**. Programa que só tem YouTube continua no site e não aparece no app, em vez de aparecer e não tocar.

| Tela | O que faz |
|---|---|
| Início | o cartão em foco aparece grande no alto; embaixo, "Na TV agora", as fileiras do painel, Continuar assistindo e Minha lista |
| Canal | programas do canal, com filtro por categoria |
| Programa | Assistir ou Continuar, Ver do começo, Pôr na minha lista, temporadas e parecidos |
| Programação | hoje e os próximos seis dias |
| Pesquisar | teclado da Roku, que também aceita voz |
| Vídeo | controles da própria Roku, volta ao ponto onde parou, emenda no próximo episódio |

- "Ao vivo" e "No ar agora" seguem a mesma regra do site: ao vivo só com transmissão ligada e com sinal.
- Programa de 18 anos pede confirmação antes de tocar.
- O app não pede cadastro. Histórico e lista ficam só no aparelho, com botão para apagar em Sobre. A audiência entra na mesma conta do site, sem saber quem assistiu.

## Instalar na sua TV para testar

1. No controle da Roku: **Início 3 vezes, Cima 2 vezes, Direita, Esquerda, Direita, Esquerda, Direita**.
2. Anote o endereço da tela, ative o modo desenvolvedor, aceite os termos e crie uma senha. A TV reinicia.
3. No computador ou celular **no mesmo Wi-Fi**, abra o endereço no navegador. Usuário `rokudev`, senha a que você criou.
4. Em Upload, escolha `tv-da-quebrada.zip` e toque em Install. O app abre sozinho.

Só cabe um app de teste por aparelho; instalar de novo troca o anterior.

### O que conferir na TV

- [ ] Abrir, andar por todas as telas e voltar; Voltar no início fecha o app
- [ ] Vídeo gravado: pausar, avançar, sair e continuar de onde parou
- [ ] Vídeo HLS e uma transmissão ao vivo de verdade
- [ ] Série: passar sozinho para o próximo episódio
- [ ] Pesquisa por voz
- [ ] Tirar a internet no meio do vídeo e na abertura
- [ ] Link direto com o app aberto (Deep Linking Tester da Roku); no simulador só foi testado na abertura
- [ ] Aparelho Roku simples, com pouca memória

## Publicar

**Beta** (sem análise da Roku): no painel do desenvolvedor, criar um app Beta e enviar o pacote. Vale 120 dias, com até 20 pessoas convidadas por e-mail. Serve para testar em casa de outras pessoas.

**Loja**: app público, com a análise automática e a certificação da Roku. Antes de enviar é preciso ter:

- programas com MP4 ou HLS no ar, com direito de exibição;
- **miniaturas de avanço (trick play) nos vídeos com mais de 15 minutos**: exigência da Roku, ainda não feita. Depende do serviço de vídeo escolhido;
- política de privacidade em `tv.daquebrada.app.br/privacidade` no ar;
- a lista acima conferida em um aparelho real.

O pacote assinado é gerado no próprio aparelho Roku (Packager). **Guarde a senha da assinatura**: sem ela não dá para atualizar o app.

### Textos e imagens da loja

- **Nome:** TV da Quebrada
- **Descrição curta (até 300):** A televisão da nossa comunidade: shows, notícias locais, cultura, lazer, turismo, gastronomia e moda da região, com programas gravados e transmissões ao vivo.
- **Descrição longa:** A TV da Quebrada reúne o que acontece perto de você: shows e bandas locais, noticiário da região, passeios, bares e restaurantes, moda e a cultura feita aqui. Escolha um canal, veja a programação do dia, continue de onde parou e monte a sua lista. É grátis e não pede cadastro.
- **Imagens:** pôster de 540x405 (o mesmo desenho de `images/icon_fhd.png`) e até seis telas de 1920x1080, tiradas da televisão com conteúdo real.

## Links diretos (pesquisa e voz da Roku)

| `mediaType` | `contentId` | Resultado |
|---|---|---|
| `movie`, `episode`, `shortFormVideo`, `tvSpecial` | número do episódio | toca o vídeo |
| `series` | endereço do programa (`jornal-da-quebrada`) | toca o episódio certo para a pessoa |
| `season` | endereço do programa | abre a página do programa |
| `live`, `liveFeed` | número da transmissão | toca, se estiver no ar |

Endereço que não existe leva ao início.

## Para programar

- `npm ci`, `npm run check` (compilador BrighterScript) e `npm run build` (gera `dist/tv-da-quebrada.zip`; falha acima de 4 MB). `TV_API_URL=http://IP:8000/api/v1 npm run build` aponta para outra API. A CI roda os três.
- Toda chamada passa por `api()` em `components/lib/api.brs`, que envia `?aparelho=roku`. No servidor, `TvApp` filtra o que toca no app e separa o cache.
- Tela nova: componente em `components/screens` com `params`, `go`, `ready`, `shown` e `takeFocus`, aberta por `MainScene`.
- Antes de cada envio, subir `build_version` no `manifest`.
- Ícones e telas de abertura: `python3 scripts/images.py`. Fonte Inter, licença em `fonts/LICENCA-Inter.txt`.

Fontes consultadas em 26/12/2026: developer.roku.com (certificação, manifesto, links diretos, publicação e preparo do aparelho).
