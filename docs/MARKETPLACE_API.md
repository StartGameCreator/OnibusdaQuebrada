# Integração com o Marketplace Lojas da Quebrada — contrato proposto

> **Status: proposta.** A API do Marketplace ainda não existe ou não foi apresentada. Este documento descreve o que o Ônibus da Quebrada espera consumir. Enquanto ela não estiver disponível, a seção "Lojas da Quebrada" usa os destaques cadastrados à mão no painel (`/admin/marketplace`) e as ofertas dos anunciantes locais.

## Princípios

- O Ônibus da Quebrada **não acessa o banco** do Marketplace. A comunicação é só por API REST com HTTPS.
- Compras, pagamentos e cadastro de lojistas acontecem **no Marketplace**. O app de ônibus só exibe vitrines e leva o usuário até lá.
- Nenhum dado pessoal do passageiro é enviado ao Marketplace. Coordenadas, quando enviadas, são arredondadas a 2 casas decimais (~1 km).
- Se a API falhar ou demorar mais de 5 s, o app usa os destaques manuais sem mostrar erro ao usuário.

## Autenticação

`Authorization: Bearer <chave>` — chave emitida pelo Marketplace para o Ônibus da Quebrada, cadastrada no painel administrativo. Ela fica criptografada no banco e nunca é enviada ao navegador.

## `GET /v1/highlights`

Parâmetros (todos opcionais):

| Parâmetro | Tipo | Descrição |
|---|---|---|
| `lat`, `lng` | número | Posição aproximada (2 casas decimais) para "lojas perto de você" |
| `region` | texto | Sempre `df-entorno` nesta fase |

Resposta `200`:

```json
{
  "products": [
    { "title": "Cesta básica", "subtitle": "Mercadinho do Zé", "image_url": "https://…", "link_url": "https://lojasdaquebrada.com.br/p/123", "price_cents": 8990 }
  ],
  "stores": [
    { "title": "Mercadinho do Zé", "subtitle": "Ceilândia Norte", "image_url": "https://…", "link_url": "https://lojasdaquebrada.com.br/l/zé", "distance_m": 850 }
  ],
  "offers": [
    { "title": "10% em lanches", "subtitle": "Lanchonete X", "link_url": "https://…", "coupon_code": "BUSAO10" }
  ]
}
```

Campos aceitos por item: `title` (até 80), `subtitle` (até 120), `image_url` e `link_url` (somente `https://`), `price_cents` (inteiro), `distance_m` (inteiro), `coupon_code` (até 30), `kind`. Campos desconhecidos são descartados e cada lista é limitada a 20 itens (`MarketplaceClient::sanitize`).

Cache no Ônibus da Quebrada: 10 minutos por região aproximada.

## Contagem de acessos

O app conta, de forma agregada e sem identificar o usuário, quantos toques levaram ao Marketplace (`POST /api/v1/marketplace/click` com `target` = `site`, `featured`, `store` ou `offer`). O total aparece no painel administrativo. Se o Marketplace quiser atribuição, os links podem receber `?utm_source=onibusdaquebrada&utm_medium=app`; o app não acrescenta identificadores.

## Pendências para ativar

1. O Marketplace publicar a API (ou outra equivalente) e emitir a chave.
2. Cadastrar a URL base e a chave em **Admin → Lojas da Quebrada** e marcar "Buscar destaques pela API".
3. Testar em homologação. A integração só deve ser considerada concluída depois desse teste.
