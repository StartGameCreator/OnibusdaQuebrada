# Imóveis da Quebrada — imoveis.daquebrada.app.br

Portal de imóveis (venda e aluguel) do DF e Entorno, no mesmo visual da Daquebrada (amarelo, preto e branco) e com a organização dos grandes portais de imóveis: busca por finalidade, tipo e lugar, filtros completos, lista + mapa com etiquetas de preço, página do imóvel com galeria, contato e anúncios parecidos. Nenhum elemento visual, marca ou texto de terceiros foi usado.

> O endereço usado é **imoveis.daquebrada.app.br** (sem acento). Domínios com acento existem, mas viram `xn--…` e confundem as pessoas; se quiser, `imóveis.daquebrada.app.br` pode só redirecionar para ele.

## Para quem procura

- **Busca**: Comprar/Alugar, tipo, cidade ou região administrativa (com sugestões), texto livre.
- **Filtros**: preço mínimo/máximo, quartos, banheiros e vagas mínimos, área, mobiliado, pets, financiamento, só com fotos e comodidades. Tudo na URL: dá para compartilhar uma busca.
- **Ordenação**: relevância (destaques primeiro), mais recentes, menor/maior preço, maior área.
- **Mapa**: etiquetas de preço, realce ao passar o mouse no cartão, "Buscar nesta área".
- **Imóvel**: galeria em mosaico + tela cheia (teclado e toque), custos (aluguel + condomínio + IPTU/12 = total por mês), características, comodidades, mapa (exato ou área aproximada de 300 m), anunciante com selo de CRECI conferido, contato por formulário e WhatsApp, compartilhar, favoritar, denunciar, parecidos na região.
- **Favoritos** com a mesma conta Google dos outros sites, **Messenger** da Daquebrada, **dicas contra golpes**.

## Para quem anuncia (`/anunciar`, `/painel`)

- Cadastro como **proprietário**, **corretor** ou **imobiliária** (CRECI obrigatório para os dois últimos; a moderação confere e libera o selo).
- Editor em etapas: imóvel, valores, endereço com marcação no mapa (e opção de mostrar ou não o endereço), título/descrição e fotos.
- Ciclo: rascunho → **análise** → no ar por 60 dias → renovar, pausar, marcar como vendido/alugado. Mudar só preço/condomínio/IPTU mantém no ar; mudar conteúdo ou fotos volta para análise.
- Contatos recebidos no painel (com WhatsApp/ligar/e-mail) e contagem de cliques no WhatsApp. O telefone do anunciante nunca aparece na página: só abre a conversa quando alguém toca no botão.

## Banco de fotos em WebP

1. No celular/computador, antes de enviar, a foto é reduzida para no máximo 2560 px (JPEG 90%). Isso também resolve HEIC do iPhone no Safari.
2. O servidor guarda o arquivo só até converter (fila `media`) e gera **WebP em 480, 960 e 1600 px** (lado maior; nunca amplia), qualidade 82, com a rotação EXIF corrigida, **sem metadados** (inclusive GPS da câmera) e uma miniatura borrada de ~200 bytes para a página não "pular".
3. O original é apagado. As versões vão para o disco público com nome UUID e `Cache-Control: public, max-age=31536000, immutable`; o Nginx serve direto, sem passar pelo PHP.
4. O site usa `srcset`/`sizes`: o celular baixa 480 ou 960 px, o computador 1600 px.

Teste real feito aqui com uma foto de 4000×3000 px (JPEG de 7 MB): WebP de 12 KB (480), 67 KB (960) e 301 KB (1600) — cerca de 95% menos dados que o original, em ~1 s. Foto menor que 600 px no menor lado é recusada com mensagem clara.

Comandos:

```bash
php artisan imoveis:webp --stats        # quanto o WebP economizou
php artisan imoveis:webp --pending      # converte fotos paradas na fila (também roda a cada 10 min)
php artisan imoveis:webp --reencode     # refaz as versões (mudou qualidade/tamanhos)
php artisan media:webp news/covers                 # simula converter imagens antigas (ex.: capas de notícias)
php artisan media:webp news/covers --apply --news  # converte e atualiza as matérias
```

Requisitos: extensão **GD com WebP** (`php -r 'var_dump(gd_info()["WebP Support"]);'`) e **exif** no PHP; worker da fila `media` (Horizon). Configuração em `config/onibus.php → realestate` (`REALESTATE_PHOTO_DISK`, `REALESTATE_WEBP_QUALITY`).

## Moderação (Administração → Imóveis: moderação)

Aprovar, recusar (com motivo que o anunciante vê), tirar do ar, destaque por 7/15/30 dias (sem cobrança automática: o valor comercial vem do painel comercial), conferir CRECI, suspender anunciante (pausa todos os anúncios) e tratar denúncias. Moderador, comercial e superadmin.

## Compartilhamento

`og-image.png` no mesmo padrão dos outros sites. Links `/imovel/...-{id}` abertos por robôs de redes sociais recebem `GET /api/v1/imoveis/og/{id}` (foto de capa, preço, quartos, área e bairro), via `map $http_user_agent` no Nginx, igual ao portal de notícias.
