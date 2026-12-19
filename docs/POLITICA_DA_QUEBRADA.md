# Política da Quebrada

**politica.daquebrada.app.br** (`politica-web/`, porta de desenvolvimento 5183). Portal de política com a cara do Notícias da Quebrada e filtros do IBGE (estado → cidade) em todas as listas.

## Como funciona por dentro

- É a **mesma redação** do portal de notícias: mesmas pessoas, mesmo editor, mesma revisão, mesma IA de apoio, mesma errata. No painel (**Notícias**), a **editoria** escolhe o portal: as editorias de política aparecem no grupo "Política da Quebrada".
- Ao escrever uma matéria de política, o painel pede **estado** e **município** (lista do IBGE) e mostra a **esfera**: municipal (tem cidade), estadual (só estado) ou nacional (sem estado, ou marcando "assunto nacional que afeta este estado").
- Matéria de política **não pode ser patrocinada** (o sistema desliga).
- Pautas enviadas pelo site de política chegam na mesma fila de pautas, marcadas como política.

## No site

- Capa igual à do portal de notícias (urgente, carrossel, destaques, feed com "Veja mais", editorias, mais lidas, rádio).
- **Sua região**: o leitor escolhe estado e cidade (IBGE); a capa mostra primeiro a política de lá e o topo ganha o atalho.
- **Política por estado** (`/estados`): as 27 UFs com quantas matérias cada uma tem.
- **Estado e cidade** (`/estado/sp`, `/estado/sp/1234`): feed do lugar, cidades com matérias (com contagem) e filtro por esfera.
- **Nacional** (`/nacional`): Congresso, governo federal, tribunais superiores.
- Filtro **estado → cidade → esfera** também em editorias, vídeos, últimas e busca (fica no endereço: `?uf=SP&cidade=…&esfera=municipal`).
- Menu da esquerda para a direita (celular) com busca, capa, editorias, sua região e todos os sites da Daquebrada.
- Expediente com os compromissos da cobertura política (apartidário, direito de resposta, fontes oficiais, pesquisas só registradas).

## Editorias iniciais

Câmaras e prefeituras · Estados e DF · Congresso Nacional · Governo federal · Justiça e controle · Eleições · Fiscalize · Entrevistas · Opinião. Dá para renomear, recolorir, criar e desativar em **Painel → Notícias → Editorias**.

## Para pôr no ar

1. `php artisan migrate` (000044).
2. DNS de `politica.daquebrada.app.br`, nome no certificado (linha do `certbot` no topo do nginx) e recarregar o nginx.
3. `POLITICA_FRONTEND_URL=https://politica.daquebrada.app.br` no `.env` da API; `politica-web/.env` a partir do `.env.example`; `npm install` e build (o `deploy-producao.sh` já inclui).
4. Estados e municípios precisam estar importados (`php artisan geo:ibge`, já usado pelo Cultura e pelo Profissionais).

## Também no Notícias da Quebrada

Os mesmos filtros (estado → cidade → esfera, `/estados`, `/estado/{uf}/{cidade}`, `/nacional`) valem em noticias.daquebrada.app.br. No painel, todas as matérias usam o seletor do IBGE.
