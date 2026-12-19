# Marceneiros da Quebrada

Marketplace e SaaS de marcenaria em **marceneiro.daquebrada.app.br** (ADR-063). Dentro do ecossistema Daquebrada: mesma API Laravel, mesmo login Google, Messenger, Reverb e painel administrativo. Banco PostgreSQL.

> **Situação honesta (13/12/2026):** fases **1 a 4** implementadas (na 4, sem projetos digitais e sem cobrança de assinaturas). Os motores da fase 2 (paramétrico e interpretação) são PHP puro e **foram executados aqui** contra projetos de referência calculados à mão (`php scripts/marcenaria-selftest.php`: 23 ok). O frontend passou em `tsc`/`vite build` e o 3D foi conferido em navegador headless. A camada Laravel (migrações, seeders, rotas, gravação) **não foi executada** (sem Composer neste ambiente). A integração com o Mercado Pago está escrita mas **não testada** e fica desligada até o teste no sandbox. As fases 5 e 6 têm só o modelo de dados.

## 1. Arquitetura

| Camada | Onde |
|---|---|
| Domínio | `backend/app/Domains/Marcenaria/` (`Models`, `Services`, `Support/McCatalog.php`, `Jobs/ProcessMcMedia.php`) |
| API pública | `Api/V1/Marceneiro/MarceneiroPublicController` → `/api/v1/marceneiro/*` |
| Cliente logado | `MarceneiroMeController` → `/api/v1/marceneiro/*` (Sanctum) |
| Painel da empresa (tenant) | `MarceneiroPanelController` → `/api/v1/marceneiro/painel/{workshop}/*` |
| Superadmin | `Admin/MarcenariaAdminController` → `/api/v1/admin/marcenaria/*` (super_admin ou woodwork_admin) |
| Site | `marceneiro-web/` (React 19, Vite, Tailwind v4, TanStack Query, porta 5185) |
| Admin | `frontend/src/modules/admin/MarcenariaAdminPage.tsx` (`/admin/marcenaria`) |
| Banco | migrações 000048 (fundação), 000049 (engenharia), 000050 (comércio/gestão) — tabelas `mc_*`, ver `docs/BANCO_DE_DADOS.md` |

### Multiempresa (tenant)
- O tenant é a vitrine (`mc_workshops`). Pessoa ↔ empresa por `mc_workshop_members` (papel + situação).
- Toda ação do painel chama `WorkshopAccess::member($user, $workshopId, $permissão)`: sem vínculo ativo ou sem permissão → 403. Depois disso, toda consulta filtra por `workshop_id`.
- Papéis e permissões (`McCatalog::PERMISSIONS`): **owner** (tudo), **manager**, **designer**, **cutting_operator**, **assembler**, **collaborator**. Permissão `x.manage` inclui `x.view`.
- Convites: token aleatório de 40 caracteres, guardado só o hash SHA-256, validade de 7 dias, aceito apenas pela conta com o mesmo e-mail.

### Regras comerciais
Nada fixo no código. `mc_settings` (via `PlatformSettings`) guarda comissão (pontos-base), comissão mínima, aprovação obrigatória de vitrine, preço do destaque, preço e cota de crédito de IA, validade de orçamento, limite de pedidos por dia, comissão de projetos digitais e publicidade de fornecedores. Campo vazio = recurso sem cobrança/desligado. Toda alteração é auditada.

### Privacidade e segurança (LGPD)
- CPF/CNPJ (validados por dígito), telefones, endereço da oficina, endereço da visita, e-mail/telefone do cliente no CRM e tokens de pagamento: cast `encrypted`. Vitrine mostra o documento mascarado.
- Localização: só quando a pessoa toca em “Perto de mim” (uma leitura, 3 casas decimais, não guardada). Ponto da oficina arredondado a 2 casas.
- Avaliação só de pedido concluído (uma por pedido); exibe primeiro nome + inicial.
- Limites de requisição por rota (orçamento, visitas, conversa, convites, criação de vitrine).

## 2. Fases

| Fase | Conteúdo | Situação |
|---|---|---|
| 1 | Arquitetura, banco, autenticação, multiempresa, identidade visual, marketplace, cadastro de profissionais | **Implementada** (não executada no backend) |
| 2 | Assistente (regras + IA opcional), requisitos com origem/confiança/validação, motor paramétrico em mm (balcão, aéreo, guarda-roupa, estante), editor de módulos, 3D e vista frontal, validação técnica | **Implementada** (motores testados; camada Laravel não executada) |
| 3 | Catálogo de chapas/fitas/ferragens com preço, plano de corte (MaxRects e guilhotina), retalhos, lista de materiais, etiquetas com QR, manual de montagem, liberação com checksum (ADR-065) | **Implementada** (motores testados; camada Laravel não executada) |
| 4 | Orçamento automático versionado, aceite, pedidos, Mercado Pago marketplace (OAuth da marcenaria, split com marketplace_fee, webhook com assinatura, estorno), baixa manual opcional, garantia, avaliação (ADR-066) | **Implementada** sem projetos digitais e assinaturas; Mercado Pago não testado (desligado) |
| 5 | Fornecedores e cotações, produção em Kanban, estoque, financeiro | Tabelas prontas |
| 6 | Homologação, testes de ponta a ponta, relatórios | — |

Decisão do responsável: testes automatizados primeiro nos **motores** (geometria paramétrica, plano de corte, orçamento) com projetos de referência. Fase 2: feito para o motor paramétrico e a interpretação.

### Motor paramétrico (ADR-064)
- **Entrada:** módulos lado a lado (`template` + `params` em mm) e regras construtivas. Largura, altura e profundidade são obrigatórias — o motor nunca completa medida; os demais parâmetros têm padrão e o resultado diz quais vieram do padrão (`origin`).
- **Construção padrão:** laterais passantes; base e tampo entre as laterais; balcão com travessas (recebe a bancada) e pés; fundo em canal (HDF 6 mm, canal de 8 mm a 10 mm da borda) ou pregado; portas e frentes sobrepostas com folga de 3 mm; prateleiras reguláveis com recuo de 20 mm; gavetas com caixa em MDF 15 mm sobre corrediça telescópica (maior comprimento comercial que cabe).
- **Saída:** peças (comprimento no sentido do veio quando há veio, largura, espessura, quantidade, fita por borda, posição 3D), ferragens com a regra que gerou cada quantidade, ligações (minifix + cavilha, dobradiça, corrediça, suporte, encaixe, parafuso), áreas por uso, metros de fita, avisos (porta larga, prateleira que enverga, peça maior que a chapa, fixação na parede) e erros. Hash SHA-256 da geometria em cada versão.
- **Regras práticas marcadas para conferência:** dobradiças pela altura da porta (até 900: 2; 1500: 3; 2000: 4; 2400: 5), minifix pela profundidade (até 400: 2; 600: 3; acima: 4), vão máximo de prateleira (15 mm: 700; 18 mm: 900; 25 mm: 1200), folga de corrediça 13 mm por lado. Cada marcenaria ajusta em *Projetos → Regras construtivas* conforme os catálogos que usa.

### Interpretação da descrição
- **Regras (grátis, sempre):** tipo de móvel, ambiente, medidas com rótulo (“largura de 1,80 m”), formato A × B × C (com confiança baixa e pedido de confirmação da ordem), quantidades (“3 portas”, “duas gavetas”), cores, materiais e recursos. Número sem unidade vira pergunta. Cada requisito guarda o trecho de origem.
- **IA (opcional):** Gemini com a conta ou chave que o próprio projetista conectou na Daquebrada. A resposta só vira requisito se passar nas travas: chave conhecida, trecho citado existe no texto, medida sai de número escrito no trecho, confiança limitada a 0,8. O que cair numa trava aparece como “descartado” com o motivo.
- Tudo entra **pendente**; só o projetista confirma, rejeita ou corrige.

## 3. Manual do cliente
1. **Buscar**: em *Encontrar marceneiro*, filtre por cidade (lista do IBGE), bairro, especialidade, tipo de profissional, nota mínima, preço inicial, “só quem aceita pedidos” ou “perto de mim”.
2. **Vitrine**: veja portfólio por tipo de móvel (fotos e vídeos), serviços com preço inicial, garantia, condições de pagamento, dados legais e avaliações.
3. **Pedir orçamento**: descreva o que precisa com medidas aproximadas. A medida exata é tirada na visita técnica.
4. **Visita técnica**: escolha um horário livre (mínimo 24 h de antecedência). O endereço só é visto pela marcenaria.
5. **Conversar**: tudo fica em *Conversas*. Avisos chegam em tempo real quando o Reverb está ligado.
6. **Acompanhar/cancelar**: em *Meus pedidos*.
7. **Pagamento**: nesta fase é combinado direto com o profissional. O pagamento pela plataforma chega na fase 4.

## 4. Manual do profissional
1. **Criar vitrine** em *Seja profissional* (até 3 por pessoa). Ela nasce como rascunho.
2. **Completar** em *Painel → Vitrine*: logo, capa, “Sobre” (mín. 40 letras), especialidades, WhatsApp ou telefone, cidade, raio de atendimento, prazo médio, preço inicial, garantia e pagamento. CPF/CNPJ é validado e fica criptografado.
3. **Portfólio**: crie trabalhos por tipo de móvel e envie fotos (convertidas para WebP em 480/960/1600 px) ou links de vídeo (YouTube, Instagram, TikTok, Vimeo, Dailymotion, Google Drive). O limite de mídias vem do plano.
4. **Enviar para publicação** na *Visão geral* quando o checklist estiver completo. Se a plataforma exigir aprovação, a vitrine fica *em análise*.
5. **Pedidos**: mova cada pedido no funil (novo → em contato → visita marcada → orçamento enviado → fechado/perdido).
6. **Agenda**: cadastre janelas semanais (dia, início, fim, duração) e confirme/conclua/cancele visitas.
7. **Clientes**: quem pede orçamento entra automaticamente; dá para cadastrar manualmente, com etiquetas e anotações.
8. **Equipe**: gere convite por e-mail + papel e envie o link. O dono não pode ser removido.
9. **Avaliações**: responda publicamente.

## 4.1 Manual do projetista — Projetos
1. *Painel → Projetos → Novo projeto*: a partir de um pedido de orçamento (a descrição do cliente vem junto) ou avulso.
2. **Interpretar**: “regras” (grátis) ou “com IA”. Confira a lista: confirme, rejeite ou corrija cada requisito. Perguntas sugeridas aparecem em azul para você mandar ao cliente.
3. **Módulos**: escolha o modelo, informe as medidas em mm e ajuste portas, gavetas, prateleiras, vãos, rodapé e fundo. “Usar medidas confirmadas no módulo 1” copia largura/altura/profundidade confirmadas.
4. **Gerar projeto**: o motor calcula. Erros impedem a gravação das peças; avisos são para você decidir. Veja em 3D (esconda as frentes para ver o interior), vista frontal com cotas, lista de peças e ferragens.
5. **Validação técnica** (quem tem `projects.validate`: dono, gerente, projetista): depois de conferir no local, marque todos os itens e valide. Qualquer alteração depois volta o projeto para preliminar.
6. Cada geração cria uma versão; o histórico fica em *Versões*.
7. O cliente vê o projeto em *Meus projetos* (exceto rascunho), sempre com o aviso de preliminar até a validação.

## 4.2 Manual do projetista — Produção (fase 3)
1. **Catálogo** (*Painel → Catálogo e retalhos*): cadastre as chapas que você compra (espessura, formato, veio) e as fitas, e informe os preços. Cadastre suas ferragens e ligue cada uma a um item do motor (“Usar no motor como”). Itens genéricos não têm preço.
2. **Materiais do projeto**: em *Produção → Materiais*, escolha a chapa para cada uso (caixa 18 mm, frentes 18 mm, fundo 6 mm…) e a fita por espessura. A espessura precisa bater com a do cálculo.
3. **Plano de corte**: escolha MaxRects (melhor aproveitamento) ou guilhotina (esquadrejadeira, com sequência de cortes numerada), serra e refilo, e se usa retalhos. O sistema testa várias combinações e fica com a de menos chapas. Sobras aparecem tracejadas.
4. **Finalizar o plano** (exige validação técnica da versão atual): os retalhos usados saem do estoque e as sobras viram retalhos novos.
5. **Lista de materiais**: chapas pelo plano, fita com 10% de perda, ferragens; custo só do que tem preço no catálogo.
6. **Manual de montagem**: gerado das ligações entre as peças. Imprima ou salve em PDF pelo navegador.
7. **Etiquetas**: uma por peça cortada, com QR que abre o projeto no painel. Sem plano final e validação, saem marcadas PRELIMINAR.
8. **Liberação**: registra a versão do documento com a assinatura (checksum) do conteúdo, para saber exatamente o que foi para a produção.

## 4.3 Manual do projetista — Orçamento e vendas (fase 4)
1. Em *Projeto → Produção e orçamento → Orçamento*: escolha a modalidade (móvel montado, kit ou só projeto), lance os serviços (mão de obra, montagem, frete…), custos indiretos, margem, imposto e desconto, e toque em **Calcular**. Os materiais vêm da lista de materiais; item sem preço no catálogo bloqueia.
2. O cálculo mostra o preço ao cliente, a comissão da plataforma (regra do superadmin) e quanto você recebe (antes da tarifa do Mercado Pago).
3. **Salvar** cria um rascunho; **Enviar ao cliente** só depois da validação técnica. Orçamentos anteriores enviados ficam “substituídos”.
4. O cliente aceita informando o endereço; o pedido aparece em *Vendas*.
5. *Vendas → Ligar minha conta Mercado Pago* (só o dono): o dinheiro cai na sua conta já com a comissão separada. Enquanto o pagamento pelo site estiver desligado, combine por fora e, se a plataforma permitir, dê baixa manual.
6. Pedido pago → **Iniciar produção** (exige projeto validado e plano de corte final) → Pronto → Entrega/Montagem → **Concluir** (registra a garantia legal de 90 dias + a sua política). O cliente pode avaliar.
7. Estorno (só o dono, pedido pago e ainda não em produção) devolve pelo Mercado Pago.

## 4.4 Cliente — orçamento e compra
Orçamento chega por aviso e em *Meus projetos*. Ao aceitar, o pedido vai para *Minhas compras*, com o botão de pagamento (quando ligado), a situação passo a passo, a garantia e a avaliação ao final. O pagamento só aparece como aprovado depois que o Mercado Pago confirma para a plataforma.

## 4.6 Gestão da marcenaria (ADR-067)
- **Produção**: cada pedido em produção vira um cartão. Avance ou volte a etapa com as setas, escolha o responsável e o prazo (atrasados ficam em vermelho). Mudar o pedido para “Em acabamento”, “Pronto” ou “Concluído” em Vendas move o cartão sozinho.
- **Estoque**: lance entradas (compra), saídas (uso, perda) e ajustes (contagem — define o saldo). Defina o mínimo de cada item para receber o aviso de estoque baixo. Só itens com algum lançamento são controlados; nesses, o plano de corte final baixa as chapas novas e o início da produção baixa as ferragens ligadas ao motor.
- **Financeiro**: contas a pagar e a receber, com “Paguei/Recebi” e cancelamento. Vendas pagas pelo site entram sozinhas com a tarifa do Mercado Pago e a comissão. O fluxo de caixa mostra recebido, pago, em aberto e o saldo previsto mês a mês.
- **Relatórios**: lucro e margem por pedido (custo do orçamento, impostos, comissão e tarifa) e aproveitamento/sobra de chapa dos planos dos últimos 90 dias. Despesas fixas aparecem no fluxo de caixa, não no lucro do pedido.
- **Garantias**: vigentes, acionadas e vencidas; registre o acionamento e o fim do atendimento.
- **Conversa**: clipe para foto, vídeo ou PDF; microfone grava áudio (até 3 min). “Pedir aprovação de alteração” manda um cartão que o cliente aprova ou recusa — fica registrado.

## 4.7 Cliente — montagem e anexos
Com o pedido pronto, a página da compra mostra “Agendar montagem”: escolha um horário livre e a marcenaria confirma. Na conversa você pode mandar fotos do ambiente, áudio, vídeo e PDF; só você e a marcenaria veem.

## 4.8 Cotações com fornecedores (ADR-068)
Painel → **Cotações** → Nova cotação: escolha um projeto (as chapas vêm do plano de corte; fitas e ferragens da lista) ou digite itens avulsos, as áreas (chapas, ferragens, fitas…) ou fornecedores específicos e o prazo para respostas. Seus preços e os dados do cliente não vão para o fornecedor. A tela compara item a item (o menor preço fica em verde), mostra o mais barato completo, o mais rápido e quanto sairia comprando cada item de quem cobra menos. **Escolher** lança a conta a pagar; **Mercadoria recebida** dá entrada no estoque dos itens que existem no seu catálogo.

## 4.9 Projetos digitais e plano
**Projetos digitais**: escolha um projeto validado com plano final, dê título, preço e licença e confirme que pode vendê-lo. O pacote (3D, plano de corte, lista sem preços, manual) é congelado; envie arquivos extras (PDF, DXF, ZIP, SKP…) e uma capa; publique. Comprador só acessa depois do pagamento; o primeiro acesso conclui a venda. **Plano**: veja o plano atual e peça um pago; a equipe combina o pagamento e ativa.

## 4.10 Fornecedor (`/fornecedor`)
Cadastre a empresa, as áreas e os estados atendidos. Depois da aprovação, as cotações da sua área e região aparecem na lista; preencha o preço unitário do que tem, prazo e validade. O total é calculado pela plataforma. Você é avisado se foi escolhido.

## 4.11 Cliente — projetos prontos (`/projetos-prontos`)
Veja a prévia 3D, o que vem no pacote e a licença; compre e pague. Depois do pagamento, abra em Minhas compras: 3D, plano de corte, materiais e manual (com impressão/PDF) e arquivos para baixar (cada link vale 10 minutos).

## 4.12 Avisos por WhatsApp e publicidade
**Avisos** (menu → Avisos): a pessoa deixa o celular, escolhe os assuntos e aceita. As mensagens só trazem o assunto. Enquanto a plataforma não tiver provedor de WhatsApp ligado, nada é enviado (a tela avisa). Sair apaga o número.
**Publicidade**: anunciantes compram os espaços “Marceneiros: banner” e “fornecedor patrocinado no painel” pelo fluxo normal de anúncios. Os fornecedores patrocinados só aparecem se a regra “Publicidade de fornecedores ligada” estiver ativa.

## 4.13 Cobranças de segundo nível (superadmin)
Admin → Marceneiros → **Cobranças**: cada serviço mostra o uso dos últimos 30 dias (quantas vezes, quantas marcenarias e pessoas). Hoje todos estão **liberados**. Para cobrar: escolha quem paga (marceneiro ou cliente, quando o serviço permite), o preço por uso e a franquia grátis do mês, marque “Cobrando” e salve. Marceneiro paga com crédito pré-pago (lance a recarga em “Carteiras” depois de receber; sem saldo o serviço para com aviso). Cliente paga dentro do orçamento do projeto, como “Serviços da plataforma”, e o valor vai para a plataforma no repasse do pagamento. No painel da marcenaria, **Plano → Consumo do mês** mostra o uso e o que estaria sendo cobrado.

## 4.14 Chamadas, antivírus, pagamentos à plataforma e prontidão (ADR-071)
- **Chamadas**: na conversa, ícones de telefone (voz) e câmera (vídeo). Quem recebe vê “Atender/Recusar” em qualquer tela do site; na equipe, toca para todos e o primeiro que atende fica com a chamada. Nada é gravado; a conversa registra só “Chamada de voz · N min”. Os ícones só aparecem quando as chamadas estão ligadas.
- **Antivírus**: fotos, áudios, vídeos, PDFs e arquivos de projeto digital passam pelo antivírus antes de serem guardados (quando instalado).
- **Pagar à plataforma pelo site**: em Plano, “Assinar/Renovar pelo site” e, no Consumo, “Recarregar crédito” — só aparecem quando a cobrança pela plataforma estiver ligada; o plano e o crédito entram sozinhos quando o Mercado Pago confirma.
- **Prontidão** (superadmin): Admin → Marceneiros → Prontidão lista o que está configurado e o que falta, com o que fazer em cada item.

## 4.15 Tutorial com balões (ADR-072)
Na primeira vez em cada tela, balões explicam as funções: para o **cliente** (início, busca, vitrine, conversa e acompanhamento da compra), para o **marceneiro** (painel com todas as abas, montagem de projeto e conversa) e para o **fornecedor**. Dá para pular a qualquer momento. O botão “?” no canto inferior esquerdo reabre as dicas da tela; em **Avisos → Dicas do site** é possível ver todas de novo. Quem entra com a conta não vê as mesmas dicas repetidas em outro aparelho.
**Para a equipe**: os textos ficam em `marceneiro-web/src/tour/tours.ts`. Para apontar um balão para um botão novo, marque o elemento com `data-tour="nome"` e use esse nome no passo.

## 4.16 ERP — painel executivo, filiais e perfis (ADR-073)
- **Menu**: as telas do painel agora ficam em grupos (Comercial, Engenharia, Produção e estoque, Financeiro, Atendimento, Marketplace, Configurações). Clique no nome do grupo para recolher; o navegador lembra. No celular o menu é a faixa rolável de sempre.
- **Busca rápida**: `Ctrl+K` (ou `/`) abre “Ir para…”; digite parte do nome (“fili”, “estoque”) e Enter.
- **Painel executivo**: faturamento, vendas, ticket médio, orçamentos, conversão, produção (por etapa e atrasos), estoque e corte, agenda e produtividade, com comparação ao período anterior. Filtre por período, canal e filial; baixe a planilha (CSV) ou imprima. Custos e margem só aparecem para quem tem “ver custos”; contas só para quem tem “ver financeiro”. O que ainda não é medido aparece listado no rodapé.
- **Filiais e depósitos**: toda marcenaria começa com a Matriz e o Depósito principal. Cadastre outras filiais e depósitos (chapas, retalhos, showroom, veículo).
- **Perfis de acesso**: para acesso sob medida, crie um perfil marcando as permissões e escolha-o para a pessoa em Equipe. Você só consegue marcar permissões que você mesmo tem; ninguém muda o próprio acesso; o dono sempre tem tudo.
- **Módulos por plano** (superadmin): cada plano pode listar módulos do ERP e cada marcenaria pode ter exceções, mas só valem quando a regra “ERP: limitar módulos pelo plano” estiver ligada. Hoje está desligada: tudo liberado.

## 4.17 PDV de balcão e caixa (ADR-074)
- **Abrir**: menu Comercial → *PDV (balcão)* (abre em tela cheia). Escolha o caixa; se estiver fechado, informe o troco inicial e abra.
- **Vender**: toque no produto ou leia o código (leitor USB, câmera ou digitando + Enter). Etiqueta de balança é lida sozinha (peso ou preço, conforme Configurações do PDV). Chapa abre a janela de **peça cortada**: medidas, quantidade, fita nos lados longos/curtos e se cobra só a área ou a chapa inteira — o preço aparece na hora. Aba *Sobras* vende retalhos pelo preço do m².
- **Atalhos**: F2 busca · F4 cliente · F8 suspende · F9 recebe · Esc fecha janelas.
- **Receber**: lance uma ou mais formas (dinheiro, débito, crédito, Pix, transferência, boleto, a prazo). Só dinheiro dá troco. Cartão e Pix você confere na maquininha ou no banco — comprovante mostrado pelo cliente não vale. Boleto e a prazo pedem cliente e viram parcelas em Contas a receber.
- **Desconto**: até o limite definido pela gestão; acima disso só quem tem permissão de desconto.
- **Sem internet**: o PDV continua vendendo com o catálogo guardado no aparelho, só em dinheiro e maquininha. O cupom sai “provisório” e a venda sobe sozinha quando a internet voltar; diferenças (preço mudou, estoque, desconto) aparecem para conferir em *Vendas do balcão*.
- **Cupom**: impressão do navegador em bobina 58 ou 80 mm, sempre com “documento sem valor fiscal” (a nota fiscal está desligada).
- **Caixa** (Financeiro → *Caixa*): sangria e transferência pedem motivo e não passam do dinheiro da gaveta; para fechar, conte as notas e moedas — diferença precisa de justificativa. Relatório por operador e por caixa.
- **Produtos e preços**: cadastro com SKU, código de barras, unidade, custo, preço, estoque mínimo, dados fiscais (para o contador), tabelas de preço (varejo, atacado, parceiros…) e importação por planilha CSV.
- **Fila de corte do balcão**: as peças cortadas vendidas no PDV aparecem para o operador da serra marcar “cortada”.

## 4.18 Pix, maquininha, trocas e CRM (ADR-075)
- **Pix e maquininha do Mercado Pago no PDV** (aparecem quando a plataforma ligar e a marcenaria tiver conectado a conta Mercado Pago): em *Receber*, escolha *Pix Mercado Pago* (informe o e-mail de quem paga; o QR aparece na tela) ou *Maquininha Mercado Pago* (crédito, débito ou Pix na maquininha). O pagamento só entra na venda quando o Mercado Pago confirma. Se a maquininha pedir conferência, olhe o visor. Para usar a maquininha, em *Caixa › Editar caixa* escolha a Point e toque em *Colocar em modo PDV*.
- **Cobranças sem venda**: se o cliente pagou e a venda não foi concluída, a cobrança aparece no *Caixa* para estornar.
- **Troca ou devolução**: em *Vendas do balcão*, abra a venda › *Troca ou devolução de itens*, marque as quantidades e escolha devolver em dinheiro, **crédito do cliente** ou **vale-compra** (o código aparece na tela). O valor é proporcional ao que o cliente pagou. Crédito e vale são usados como forma de pagamento no PDV.
- **Cupom por e-mail**: na venda, informe o e-mail (ou use o do cadastro) e toque em *Enviar*.
- **Funil de vendas (CRM)**: Comercial › *Funil de vendas*. Arraste os cartões entre as etapas (no celular, use a lista do cartão). Ao marcar como perdido, diga o motivo. *Trazer pedidos do marketplace* coloca os pedidos de orçamento no funil. Em cada negócio registre ligações, WhatsApp e visitas, e agende lembretes.
- **Ficha do cliente**: em *Clientes*, toque no nome: dados PF/PJ (CPF/CNPJ conferido e guardado mascarado), endereço, preferências de material e acabamento, crédito na loja e tudo o que ele já comprou, pediu ou visitou.

## 4.19 Chapas, sobras, inventário e compras (ADR-076)
- **Chapas**: Produção e estoque › *Chapas, sobras e inventário*. *Entrada de chapas* cria uma chapa por unidade (código CH- e etiqueta para imprimir). Marque chapas e toque em *Reservar para projeto*: chapa reservada não vai para outro projeto. Ao finalizar o plano de corte, a chapa reservada (ou a mais antiga livre) entra em corte e as sobras recebem a parte do custo pela área. Avaria e descarte baixam o estoque; o relógio mostra o histórico.
- **Sobras**: aba *Sobras* — custo, condição, local e depósito; *editar* permite anunciar com preço (aparece na sua vitrine, sem custo). No PDV, leia o código SB- da etiqueta. O topo mostra quanto o reaproveitamento economizou.
- **Inventário**: aba *Inventário* › *Começar*, digite o que contou, *Salvar contagem* e *Fechar e ajustar* — só o que diferiu é ajustado, com a diferença em reais.
- **Fornecedores**: cadastro privado da sua marcenaria (CPF/CNPJ conferido e guardado mascarado), com nota média dos recebimentos.
- **Compras**: *Novo pedido* (o último preço pago aparece sozinho) › *Enviar para aprovação* (quem tem “aprovar compras” aprova; abaixo do limite definido em PDV › configurações, aprova sozinho) › *Marcar enviado* › *Receber*. No recebimento, use o pedido ou envie o **XML da NF-e**: o sistema reconhece o fornecedor e os itens (e aprende o código do fornecedor), você ajusta quantidades recusadas, lote e se cria chapas; as contas a pagar saem das duplicatas da nota. *Recebimentos* › *Devolver* registra devolução ao fornecedor. *Sugestão de compra* junta o que está abaixo do mínimo em rascunhos por fornecedor.

## 4.20 Produção: PCP, chão de fábrica, MRP, qualidade e máquinas (ADR-077)
- **Primeiro passo**: Produção e estoque › *Máquinas e manutenção* — cadastre máquinas e bancadas com minutos de trabalho por dia e custo/hora. Depois, em *Planejamento (PCP)* › *Etapas e expediente*, ajuste dias úteis e início do expediente e informe o **tempo médio** de cada etapa (vem em branco de propósito).
- **Ordens**: em *Prioridades*, abra a ordem › escolha as etapas › *Criar etapas*. Ajuste responsável, máquina e tempo em cada etapa. *Liberar fabricação* só aparece depois da validação técnica do projeto.
- **Apontamento**: *Iniciar*, *Pausar*, *Concluir* (pelo painel ou pelo *Chão de fábrica* no celular). A etapa só começa depois das anteriores; só termina com o checklist marcado e, se pedir, com a inspeção aprovada. *Dispensar* e *Reabrir* pedem motivo. Fotos ficam guardadas só para a equipe.
- **Programar produção**: calcula início e fim de cada etapa pela capacidade de cada máquina e avisa as ordens que vão passar do prazo. Veja em *Calendário*, *Cronograma* e *Capacidade* (vermelho = máquina acima do dia).
- **Peças e QR**: com o plano de corte final, cada peça ganha código PC- e etiqueta com QR (*Etiquetas com QR* na ordem). No *Chão de fábrica*, escolha o passo (corte, fita, furação…) e leia a etiqueta; o histórico mostra da chapa de origem até o cliente.
- **Qualidade**: em etapas com inspeção, toque em *Inspecionar* e marque cada item. Reprovou: abre não conformidade; em *Qualidade*, marque se a peça foi perdida, abra o *Retrabalho* (vira etapa da mesma ordem) e encerre com a solução. *Causas e custos* mostra o que mais se repete e quanto custou.
- **MRP**: *Necessidade de materiais* mostra o que falta para os pedidos aprovados e em produção, quando comprar e que ordem atrasa. Marque, escolha o fornecedor e gere rascunhos de pedido; *reservar* separa chapas livres para o projeto.
- **Máquinas**: preventiva por horas de uso ou data; corretiva com máquina parada bloqueia novas etapas nela até concluir. O sistema não envia comandos às máquinas.

## 4.21 Financeiro e custeio (ADR-078)
- **Comece por** Financeiro › *Contas e saldos*: cadastre banco, caixa da loja e Mercado Pago com o saldo inicial. Em *Plano de contas e recorrências*, revise as contas com seu contador e cadastre aluguel, internet etc. como recorrentes.
- **A pagar e a receber**: *Lançamento* cria um título (com parcelas, se quiser). Toque no título para *Baixar* (total ou parte, com juros ou desconto) na conta usada. Errou? *Estornar* (o dinheiro volta pelo movimento contrário; nada é apagado). Título sem baixa se *Cancela*.
- **Conciliação**: *Importar extrato* aceita OFX do banco, CSV (escolha as colunas) e o relatório de dinheiro liberado do Mercado Pago. Para cada linha, *Conciliar* com o título sugerido, *Lançar* como novo (ex.: tarifa), marcar como transferência/saque ou *ignorar*. Importar o mesmo arquivo de novo não duplica.
- **Fluxo e projeção** mostra quanto entrou e saiu por mês e o saldo previsto dia a dia. **DRE** por competência (o mês do lançamento) ou caixa (o que de fato entrou/saiu). **Inadimplência** agrupa por cliente e permite *Renegociar* em novas parcelas. **Comissões**: informe o percentual de cada vendedor e gere as contas a pagar.
- **Custeio e rentabilidade**: escolha o projeto para ver custo previsto × realizado, lucro, **margem** (lucro ÷ preço) e **markup** (lucro ÷ custo). Informe o preço do kWh e o percentual de despesas indiretas; o que faltar aparece como “sem dado”.

## 4.22 Propostas, contratos e fiscal (ADR-079)
- **Proposta**: crie o orçamento no projeto, como antes. Em Comercial › *Propostas e contratos*, abra o rascunho e preencha prazo, garantia, formas de pagamento e o **cronograma** (ex.: 30% na aprovação, 40% no início da produção, 30% na entrega — precisa somar 100%). Envie o orçamento no projeto; a partir daí ele não muda.
- **Link para o cliente**: *Gerar link* e copie (ele só aparece uma vez). O cliente abre no celular, vê a proposta sem seus custos, salva em PDF e **aprova** (nome + CPF/CNPJ), **pede alteração** ou **recusa**. Tudo fica no *Histórico de decisões* com data, hora, IP e o código do conteúdo. Aceitou na loja? Use *Aceite presencial*.
- **Depois de aprovada**: o pedido nasce sozinho; o sinal já vira conta a receber e as outras parcelas são cobradas quando o pedido entra em produção, sai para entrega ou é concluído. Botões para *Gerar ordem de produção*, *Reservar chapas* e *Pedir o que falta*.
- **Contratos**: na proposta aprovada, escolha o modelo. Campos que o sistema não sabe aparecem como [[… — preencher]]: complete na aba *Contratos* e *Enviar para aceite* (link). Em *Modelos de contrato*, ajuste os textos com seu advogado e *Marcar revisado* — os modelos vêm como rascunho.
- **Fiscal**: Financeiro › *Fiscal* deixa tudo pronto com o contador (regime, séries, certificado A1, regras com CFOP/CST/CSOSN e alíquotas). *Conferir* monta a pré-nota de um pedido ou venda e lista o que falta. **A emissão está desligada** até a homologação: os comprovantes continuam “sem valor fiscal”.

## 4.23 Entregas, montagens e assistência (ADR-080)
- **Cadastros**: em Atendimento › *Entregas e montagens* › *Veículos e equipes*, cadastre a van/caminhão e as equipes (líder, pessoas da equipe e terceirizados). Dê o papel **Montador** ou **Motorista** a quem vai a campo.
- **Agendar**: *Agendar*, escolha o pedido, o tipo (entrega, montagem ou os dois), horário, equipe, veículo e os volumes. O endereço vem do pedido. Para o **roteiro do dia**, informe a localização da marcenaria na vitrine e latitude/longitude das paradas; *Montar roteiro do dia* numera as paradas (distância em linha reta — confira no mapa).
- **No celular do montador**: ele vê só os trabalhos da equipe dele. Marca o checklist de carregamento, lê a etiqueta de cada volume, *Saí para a entrega*, *Cheguei no local*, abre o manual, o projeto 3D, as peças e as ferragens, registra ocorrências e fotos e, no fim, coleta nome, documento (guardado mascarado) e assinatura do cliente. O **termo de conclusão** sai com um código de conferência. Com ocorrência aberta, o termo registra a pendência e o pedido não conclui.
- **Assistência técnica**: o cliente pede em *Minhas compras* (com fotos); ocorrência com peça pedida também vira chamado. No chamado: o sistema sugere se está na garantia (quem decide é você), mostra a especificação original (materiais, ferragens, peças com chapa e lote), abre ordem de reposição (RP-) para o PCP, agenda visita técnica, calcula o custo (peça sem preço deixa o custo incompleto) e, fora da garantia, lança a cobrança no financeiro. O cliente acompanha e avalia depois de resolvido.

## 4.24 Pessoas e portal do cliente (ADR-081)
- **Colaboradores**: em Pessoas › *Colaboradores*, *Criar fichas da equipe* traz quem já tem acesso; cadastre também terceirizados. Informe o custo por hora (só quem vê custos enxerga) e a matrícula da folha. Anexe documentos (contrato, ASO…) e treinamentos com validade — o sistema avisa o que vence em 30 dias.
- **Horas**: cada pessoa aponta em *Minhas horas e despesas* (início e fim ou só a duração, por projeto e etapa). A gestão aprova em *Horas*. Horas aprovadas de montagem, entrega, medição e projeto entram no custo do projeto; a fábrica continua no Chão de fábrica.
- **Produtividade**: horas, ocupação da jornada, etapas do PCP, entregas, chamados e vendas de cada pessoa no período.
- **Bonificações e reembolsos**: lance o bônus na ficha; a despesa chega com foto do comprovante. Depois de aprovar, *Lançar no financeiro* cria a conta a pagar.
- **Folha**: *Conferência da folha* mostra horas, bônus e reembolsos do mês e baixa a planilha para o contador. Salário e encargos continuam na folha.
- **Portal do cliente** (`/meu-portal`): o cliente vê o que falta fazer, cada pedido com parcelas, fabricação, entrega, contrato (lê e aceita), manual de montagem, garantia e assistência, além de orçamentos e projetos em 3D.

## 4.25 Assistente e avisos automáticos (ADR-082)
- **Assistente** (Início › *Assistente*): pergunte do seu jeito — "quanto faturei no mês passado?", "quais clientes têm parcela vencida?", "qual foi o custo real do guarda-roupa da Carla?". A resposta traz o número e uma tabela, com o botão para abrir a tela. Cada pessoa só vê o que o acesso dela permite. Com o Gemini conectado, marque *Entender com IA* para perguntas mais soltas — a IA só escolhe a consulta; os números vêm do sistema. O assistente nunca altera nada.
- **Avisos automáticos** (Início › *Avisos automáticos*): ligue ou desligue cada aviso (orçamento enviado/aprovado, pagamento, produção, entrega, montagem, parcela, garantia, material em falta, documentos) e escolha a antecedência. Os avisos chegam no sino do topo, para a equipe certa e para o cliente.

## 4.26 Relatórios gerenciais (ADR-083)
- Em *Relatórios*, escolha o relatório (vendas, financeiro, estoque, chapas, produção ou pós-venda) e o período (atalhos: este mês, mês passado, últimos 90 dias, este ano).
- **Excel** e **CSV** baixam a planilha na hora; **PDF / imprimir** abre a página pronta para imprimir ou "Salvar como PDF".
- Cada pessoa vê só os relatórios do seu acesso; custo e margem aparecem só para quem vê custos.

## 4.27 Homologação, empresa demonstrativa e comentários (ADR-084)
- **Empresa demo**: `php artisan marceneiro:demo --member=seu@email:owner` cria a Marcenaria Exemplo (demo) com dados fictícios para treinar. `--attach` liga mais contas; `--remove` apaga. Detalhes em `MANUAL_ERP_MARCENEIROS.md`.
- **Comentários da equipe**: no projeto e na ordem de produção, escreva para a equipe (o cliente não vê); @Nome avisa a pessoa.
- **Bateria de testes**: `bash scripts/erp-bateria.sh` no servidor; roteiro em `HOMOLOGACAO_ERP.md`.

## 4.5 Assistente público (`/assistente`)
O cliente descreve o móvel; o site mostra o que entendeu, o que falta perguntar e, se as três medidas estiverem no texto, uma prévia 3D. O texto segue preenchido no pedido de orçamento da vitrine escolhida. Não usa IA nem guarda nada.

## 5. Manual do administrador (`/admin/marcenaria`)
- **Indicadores**: vitrines por situação, tipo e UF; pedidos, conversão, visitas, conversas, avaliações; campos das fases 2–5 aparecem zerados até existirem.
- **Vitrines**: filtrar por situação, abrir o detalhe (acesso auditado), publicar, devolver para ajustes ou suspender (recado obrigatório), selo de verificada, destaque até uma data e troca de plano. O profissional recebe aviso em tempo real.
- **Regras comerciais**: todos os valores; vazio = desligado.
- **Planos**: “Grátis” (ativo) e “Profissional” (criado **inativo**, sem preço — defina antes de ativar). A cobrança de assinatura entra na fase 4.
- **Especialidades**: criar/editar (cache público de até 10 min).
- Papel `woodwork_admin` dá acesso a esta área sem ser superadmin.

## 6. Como rodar localmente
```bash
# Linux / WSL
cd backend && composer install && cp .env.example .env && php artisan key:generate
# preencher DB_* (PostgreSQL 16+), REDIS, GOOGLE_*; MARCENEIRO_FRONTEND_URL=http://127.0.0.1:5185
php artisan migrate --seed          # cria mc_* e roda MarcenariaSeeder (+ demo fora de produção)
cd ../marceneiro-web && npm install && cp .env.example .env
cd .. && scripts/dev-start.sh marceneiro-web
```
```powershell
# Windows (PowerShell 7)
.\scripts\dev-start.ps1 -Apps marceneiro-web
.\scripts\dev-status.ps1
.\scripts\dev-stop.ps1
```
Dados de demonstração (`MarcenariaDemoSeeder`, só fora de produção): quatro vitrines marcadas “[DEMONSTRAÇÃO]”, e-mails `marcenariaN@demo.daquebrada.local`, sem fotos.

## 7. Relatório de verificação desta entrega
| Verificação | Resultado |
|---|---|
| `php -l` em migrações, models, services, controllers, seeders | sem erros |
| `scripts/audit-db.py` (estático) | 249 tabelas, 503 FKs; nenhum achado novo |
| `scripts/audit-imports.mjs` | nenhum import, namespace ou rota quebrada |
| `marceneiro-web`: `tsc --noEmit` e `vite build` | ok |
| Os outros 12 sites: `tsc --noEmit` após incluir o link do Marceneiros | ok |
| Validação de CPF/CNPJ e máscaras (`McCatalog`) | testado isolado |
| `php scripts/marcenaria-selftest.php` — 15 projetos de referência (balcão de pia, aéreo, guarda-roupa de 3 vãos, gaveteiro, cozinha com 2 módulos, estante, casos de erro, regras personalizadas, veio), determinismo do hash, 5 casos de interpretação e 2 da trava da IA | **41 ok, 0 falha** (fases 2 a 4) (o verificador também foi conferido com expectativas erradas de propósito: acusa a falha) |
| Orçamento e pagamento: 6 casos (contas do orçamento feitas à mão: custo 974,69 → preço 1.361,71, imposto 81,71, comissão 68,09; quantidade fracionada e comissão mínima; item sem preço bloqueia; sem regra no banco a comissão é zero; transições do pedido; assinatura do webhook conforme o modelo da documentação, recusando id, ts ou segredo trocados) | ok |
| Plano de corte: 7 casos (6 peças em 1 chapa nos dois algoritmos com aproveitamento de 70,76%; 7 peças em 1 chapa girando uma, 2 chapas com veio; peça maior que a chapa; retalho usado antes; sequência da guilhotina; guarda-roupa real com invariantes — sem sobreposição, folga da serra, dentro do refilo, determinístico) | ok |
| Manual e lista de materiais: 5 casos (fundo em canal antes do tampo; fundo pregado depois da caixa; divisórias antes do tampo; corrediças na etapa das frentes; contas de fita, HDF por m² e total) | ok |
| Plano de corte e etiqueta com QR renderizados em Chrome headless | conferido visualmente |
| 3D e vista frontal renderizados em Chrome headless (guarda-roupa e cozinha, com e sem frentes) | conferido visualmente |
| Migrações, seeders e rotas no PostgreSQL | **não executado** (Composer bloqueado aqui) |
| PHPUnit (`tests/Unit/MarcenariaEngineTest.php`, `MarcenariaInterpreterTest.php` — mesmos casos do self-test) | **não executado** (sem Composer); o self-test cobre os mesmos casos |

## 8. Pendências
Ver a seção *Marceneiros da Quebrada* em `docs/PENDENCIAS.md` e a cobertura item a item do PROMPT MASTER em `docs/AUDITORIA_MARCENEIROS.md`.
