# Manual do anunciante e da equipe comercial

## Para o anunciante (comércio local)

1. **Entre com sua conta Google** e toque em **Anuncie conosco** na tela inicial.
2. **Cadastre o negócio:** nome, CPF ou CNPJ, categoria, telefone e e-mail de cobrança. A equipe comercial confere os dados antes de liberar as campanhas.
3. **Crie uma campanha:** escolha um plano (preço, duração e espaços aparecem na tela), dê um nome, escolha a data de início e onde o anúncio vai aparecer.
4. **Adicione as peças:**
   - *Banner*: imagem (JPG, PNG ou WebP até 2 MB) + título.
   - *Card patrocinado*: título e texto curto.
   - *Oferta*: produto e preço no texto.
   - *Cupom*: título + código do cupom (aparece em "Ofertas e cupons").
   - *Patrocínio da rádio*: texto exibido na página da rádio.
5. **Pague** por Pix (QR Code ou copia e cola), boleto ou cartão. Depois da confirmação, a campanha vai para análise.
6. **Acompanhe:** em *Minhas campanhas → Relatório* você vê exibições, cliques e a taxa de clique por dia. Dá para **pausar**, **retomar** e **renovar** (a renovação cria uma cópia que começa no dia seguinte ao fim da atual).

Regras:

- Todo anúncio aparece com a etiqueta **Patrocinado**.
- Anúncios nunca aparecem para motoristas durante a operação.
- O anúncio é mostrado para pessoas da cidade informada no perfil delas. O número de vezes por hora para a mesma pessoa é limitado.
- Conteúdo enganoso, ilegal, de apostas ou ofensivo é recusado.

## Para a equipe comercial

Menu **Admin → Comercial e anúncios** (perfil *Gestor comercial*):

| Aba | O que fazer |
|---|---|
| Resumo | Receita do mês e total, faturas em aberto, anunciantes e campanhas, exibições e taxa de clique dos últimos 30 dias |
| Planos e preços | Criar e editar planos: nome, nível, **preço em reais**, duração, número máximo de cidades, prioridade (peso no sorteio) e espaços incluídos. Nenhum plano existe até ser cadastrado aqui |
| Espaços e AdSense | Ligar/desligar cada espaço, limite de exibições por hora por aparelho e, se quiser, o slot do AdSense usado quando não houver anúncio próprio |
| Anunciantes | Aprovar, recusar ou suspender cadastros. Aprovar dá ao usuário o perfil de anunciante |
| Campanhas | Ver as peças e aprovar ou recusar (com observação, que o anunciante vê). Campanhas aprovadas entram no ar na data de início |
| Faturas | Situação das cobranças. No ambiente de testes aparece **Simular pagamento** |

Rotinas automáticas (a cada hora): campanhas agendadas entram no ar na data de início, campanhas vencidas são encerradas e assinaturas expiradas são marcadas.

## Lojas da Quebrada

Menu **Admin → Lojas da Quebrada**: endereço do Marketplace, destaques manuais (lojas, produtos, ofertas e cupons) e, quando o Marketplace oferecer API, a URL base e a chave. O contrato esperado está em `docs/MARKETPLACE_API.md`.
