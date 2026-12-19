# Profissionais da Quebrada

Marketplace de serviços de todas as áreas em `profissionais.daquebrada.app.br` (frontend `profissionais-web/`, porta 5180 em desenvolvimento). Une quem precisa de um serviço a profissionais da região: pedreiro, eletricista, diarista, manicure, mecânico, professor, fotógrafo, contador, advogado e mais (14 áreas e cerca de 110 serviços na semente, editáveis no painel).

> **Situação.** Nada foi executado. Não houve `composer`, `npm`, migração nem testes automatizados (por decisão do responsável, os ajustes finais serão feitos na VPS). Foram feitas só verificações locais: sintaxe PHP (`php -l`), tipos TypeScript (`tsc`, com erros apenas de dependências não instaladas), auditoria de imports/rotas e um teste isolado das validações (CPF, CNPJ, serviços proibidos, frases de golpe, distância).

## Como o cliente contrata

1. **Pedido de orçamento** (`/pedir`, 4 passos): serviço › detalhes (perguntas da área, urgência, orçamento opcional) › onde (estado, cidade do IBGE, região administrativa, bairro) › enviar. Profissionais que fazem o serviço e atendem até a cidade (raio de cada um, a partir do centro dos municípios) recebem aviso em tempo real. Até **N propostas** (padrão 5, no painel). O cliente compara preço, prazo, avaliações e selos, conversa e contrata; o pedido fecha e as outras propostas são recusadas. O rascunho fica no aparelho e sobrevive ao login.
2. **Pedido direto** a um profissional (botão "Pedir orçamento" no perfil): só ele recebe.
3. **Contato direto pelo perfil:** mensagem (conversa do marketplace) e WhatsApp, este só para quem está logado e se o profissional permitir.
4. **Serviço com preço fixo:** o profissional publica pacotes (preço fechado ou "a partir de", por serviço, hora, diária, m², visita, mês, aula ou pessoa). O cliente pede e o profissional aceita.
5. **Agenda de horários:** serviço com duração pode ter agenda online. O cliente escolhe um horário livre (janelas semanais menos folgas e horários já pedidos/combinados, com antecedência mínima de 2 h) e o profissional confirma. Reserva com trava para não marcar duas vezes o mesmo horário.

Toda contratação vira um registro (`pro_orders`) com ciclo: pedido → combinado → concluído (ou recusado/cancelado). O profissional pode marcar "feito", mas só o **cliente fecha**, e só então pode avaliar. O endereço informado pelo cliente fica criptografado e só aparece para o profissional depois que ele aceita.

**Pagamento:** não passa pela plataforma. Preço, prazo e pagamento são combinados direto. A interface avisa para nunca pagar taxa ou sinal adiantado a desconhecidos.

## Confiança e segurança

- **18+** para contratar e para oferecer serviços (declaração obrigatória ao criar perfil, pedir orçamento e contratar).
- **Selo "Documento conferido":** o profissional manda CPF ou CNPJ (validado pelos dígitos) e a foto/PDF do documento. A foto vai para **disco privado**, só a moderação abre (cada abertura fica na auditoria) e ela é **apagada depois da decisão**. O número nunca aparece; fica só um HMAC (um documento por perfil) e os 4 últimos dígitos para o próprio profissional.
- **Registro profissional:** CREA, CAU, CRT, OAB, CRC, CRECI, CRM, CRO, CRP, CRN, CREFITO, CREF, COREN, CRFa, CRMV, CRF. Serviços regulamentados (marcados na árvore) só listam e só recebem pedidos de quem tem o registro **conferido** pela equipe. Um registro (conselho + UF + número) não pode estar em dois perfis.
- **Avaliações só de quem contratou:** uma por contratação concluída pelo cliente, com nota geral, critérios (pontualidade, qualidade, preço justo, comunicação, cuidado), "contrataria de novo" e resposta pública do profissional. O profissional não apaga avaliação; a moderação pode ocultar com motivo.
- **Portfólio** com fotos em WebP (400/800/1600, sem metadados), legenda e serviço; limite pelo plano.
- **Serviços proibidos** bloqueados no texto (invasão de contas, documentos falsos, armas, drogas, conteúdo sexual, "aprovação/cura garantida" etc., com tratamento de negação: "não faço documento falso" passa).
- **Golpe:** frases de pagamento adiantado são recusadas em perfil e propostas; na conversa, a mensagem passa mas entra um aviso automático da Daquebrada.
- **Sem links** em perfil, propostas, mensagens e avaliações.
- **Conversas do marketplace** (`pro_threads`) são sempre ligadas a pedido, contratação ou contato pelo perfil, respeitam bloqueios entre usuários e têm limite de conversas novas por dia e de mensagens por minuto. Não substituem nem alteram o Messenger social (que continua só entre conexões, regra 14).
- **Denúncia** de perfil, pedido, proposta, avaliação e mensagem, com cópia do conteúdo. A moderação arquiva, oculta ou oculta e suspende. Pedido removido devolve todos os créditos gastos nele.

## Cobrança (planos, créditos e destaque pago)

Escolha do responsável: **gratuito por enquanto**, com tudo pronto para cobrar depois. Nada de preço no código (regra 11).

- `pro_settings.billing_enabled = false` (padrão): toda proposta é grátis e sem limite de plano.
- **Planos** (`pro_plans`, painel): preço, período, propostas incluídas (vazio = sem limite), créditos incluídos, limites de serviços e fotos, destaque na busca e selo. A semente cria só o plano padrão **Grátis** (R$ 0).
- **Créditos por pedido:** cada serviço tem um custo em créditos (`quote_credits`, padrão 1). Com cobrança ligada, a proposta usa primeiro a cota do plano e depois créditos. Extrato completo (`pro_credit_entries`); proposta nunca vista de pedido expirado/cancelado devolve o crédito (configurável).
- **Destaque pago** (`pro_sponsorships`): por área/serviço e/ou cidade, com período, valor, exibições e cliques. No máximo `sponsored_slots` no topo da busca, sempre marcado **"Patrocinado"** (regra 12).
- **Sem pagamento online:** o profissional paga à equipe (contato configurável) e o gerente comercial ativa o plano, lança créditos ou cria o destaque no painel, com a forma de pagamento registrada e auditoria.

## Localização: formato IBGE + GPS

- **Cadastro do profissional e pedido de orçamento** usam o mesmo bloco de localização no padrão do IBGE: Estado (sigla, nome e **código IBGE da UF**, 2 dígitos), Município (nome e **código IBGE**, 7 dígitos, da lista oficial importada por `geo:ibge`), região administrativa (quando houver, como as RAs do DF) e bairro/setor.
- **Posição GPS** (botão "Usar meu GPS", alta precisão do aparelho):
  - Profissional: ponto de onde sai para atender (casa, oficina, salão). Opcional, mas recomendado.
  - Cliente: ponto do local do serviço, opcional, no pedido de orçamento.
  - A partir do GPS o sistema **sugere o município do IBGE mais próximo** (`GET /geo/nearest`, pelo centro dos municípios); a pessoa confirma.
  - O ponto precisa estar no Brasil e a até 60 km (config `pros.gps_max_km_from_city`) do centro do município escolhido, para evitar erro de cadastro.
  - Gravado com 3 casas decimais (~110 m). **Nunca sai na API pública**: outros usuários veem só bairro, região, cidade e a distância em km.
  - Trocar de município sem mandar GPS novo apaga o ponto antigo.
- **Uso:** o aviso de pedidos, a lista "Pedidos na sua área" e a busca calculam a **distância real** entre o GPS do profissional e o GPS do pedido. Sem GPS de um dos lados, usam o centro do município (malha do IBGE). Cada profissional só entra se a distância for menor que o raio de atendimento dele.
- **Busca "Perto de mim":** usa o GPS de quem busca só naquela consulta (não grava), mostra "a X km" em cada profissional e ordena do mais perto para o mais longe.
- Os navegadores só liberam o GPS em site com **https**.

## "Estou disponível" (localização obrigatória)

- Botão **"Estou disponível"** no topo (computador) e no resumo do painel. Ao tocar, aparece um **aviso obrigatório**: enquanto disponível, a localização do aparelho é usada o tempo todo, e não há como ficar disponível com a localização desligada.
- Ao confirmar, o navegador pede a permissão de localização. Sem ela, o profissional **não fica disponível**.
- Enquanto disponível:
  - uma **faixa verde fixa** no topo de todas as páginas mostra "Você está disponível · Sua localização está sendo usada" e o tempo;
  - o site manda a posição a cada 60 s ou ao andar 150 m (`watchPosition`);
  - os pedidos e a busca usam essa posição ao vivo para calcular a distância;
  - o perfil e os cartões mostram **"Disponível agora"**;
  - a busca tem o filtro "Disponível agora" e dá um pequeno peso na relevância.
- **Única forma de parar de compartilhar: "Ficar indisponível"** (botão da faixa verde). Ao desligar, a posição ao vivo é **apagada** no servidor.
- **Desliga sozinho** quando:
  - não chega posição nova há 10 min (site fechado, sem sinal ou celular bloqueado: o site não rastreia em segundo plano, regra 6);
  - passam 12 h seguidas;
  - a permissão de localização é retirada;
  - o perfil é pausado ou suspenso.
- Fica guardado só o **último ponto** (sem trilha de percurso), com ~110 m de precisão, nunca exposto. As sessões registram só início, fim, motivo e quantidade de atualizações, e ligar e desligar entram na auditoria.
- Os prazos (60 s, 10 min, 12 h) ficam em `config/onibus.php` (`pros.available_*`).

## Busca e ranking

`/buscar` e `/servicos/{área ou serviço}`: cidade (IBGE, lembrada no aparelho), região administrativa, documento conferido, 4,5+ estrelas, com preços, agenda online, atende online; ordenação por relevância, nota, número de avaliações, serviços feitos ou recentes. A relevância soma avaliação ponderada pelo número de avaliações, documento conferido, serviços concluídos, foto, texto "sobre" e plano com destaque. Profissionais aparecem para cidades cujo centro está dentro do raio máximo (80 km, config) e dentro do raio de atendimento de cada um.

## Telas

- **Site:** início (busca "do que você precisa" com sugestões + cidade, áreas, como funciona, profissionais em destaque, serviços com preço, avaliações reais, confiança, chamada para profissionais), busca/área, perfil (capa, selos, números, serviços e preços com contratar/agendar, portfólio com galeria, avaliações com resumo por critério, horário de atendimento, compartilhar, denunciar), pedido de orçamento, meus pedidos (comparar propostas), serviços contratados (confirmar e avaliar), mensagens, favoritos, como funciona, seja profissional, segurança, regras, privacidade.
- **Painel do profissional:** resumo (contadores e perfil completo), pedidos na área (com proposta), propostas, contratações, agenda (janelas semanais, folgas, horários marcados), preços, portfólio, perfil, selos (documento e registro), avaliações (responder), plano e créditos.
- **Administração:** Profissionais: moderação (números, conferência de documentos e registros com arquivo privado, denúncias, perfis), planos e cobrança (ligar/desligar, planos, pacotes, ativar plano, lançar créditos, destaque pago), áreas e serviços (árvore, conselho, créditos por pedido).
- **Compartilhamento:** `/p/{nome}` tem cartão JPEG 1200×630 próprio para WhatsApp/Facebook (mesmo gerador da Cultura, com a marca do Profissionais).

## Implantação

1. `php artisan migrate` (000035) e `php artisan db:seed --class=ProsSeeder` (áreas, serviços e plano Grátis).
2. Nginx: novo `server` de `profissionais.daquebrada.app.br` e o domínio no certificado (ver `infrastructure/nginx/production.conf`).
3. `.env`: `PROFISSIONAIS_FRONTEND_URL=https://profissionais.daquebrada.app.br`. O frontend usa `profissionais-web/.env.production` com `VITE_API_URL` e as chaves do Reverb.
4. Agendador ligado: `profissionais:expire-requests` e `profissionais:expire-plans` (de hora em hora).
5. `scripts/deploy-producao.sh` já inclui `profissionais-web` no build.
6. Se o IBGE já foi importado (`geo:ibge --centroids`), a busca por raio funciona para todo o país; sem centros, cada pedido chega só a quem é da mesma cidade.


## Contato no perfil: WhatsApp, redes sociais e Messenger

- **WhatsApp:** no painel (Meu perfil → Contato e redes sociais). Preenchido, aparece no perfil o botão verde **Chamar no WhatsApp** para qualquer visitante, sem precisar entrar. O clique passa por `/api/v1/profissionais/p/{slug}/whatsapp`, que manda para a conversa do WhatsApp com a mensagem "Olá, {nome}! Vi seu perfil no Profissionais da Quebrada e queria um orçamento.". O número não fica escrito na página. O painel mostra quantos cliques o botão recebeu. Vazio = sem botão.
- **Redes sociais:** Instagram, Facebook, TikTok, YouTube, LinkedIn, Kwai, X, Threads, Pinterest e Behance. Aceita o link do perfil ou só o @usuário; link de outro site no campo de uma rede é recusado. Aparecem como botões coloridos abaixo do "Sobre".
- **Messenger da Daquebrada (padrão LinkedIn):** no perfil, **Conectar** envia convite; o profissional aceita no Messenger; depois o botão vira **Mensagem** e abre a janelinha de conversa no canto da tela (o mesmo Messenger dos outros sites). Se quem recebeu o convite abre o perfil de quem convidou, aparece **Aceitar conexão**. Regras do Messenger mantidas (conexões aceitas, 16+, bloqueio e denúncia).
- **Mensagem pelo site:** o chat do marketplace, ligado ao pedido/contratação, continua existindo separado.


## Mapa "Online agora"

- **Cliente (`/mapa`, link no menu, na home e no menu do celular):** mapa com todos que estão com "Estou disponível" ligado. Busca por nome/serviço, área → serviço, estado → município (lista do IBGE), "Só verificados" e **Perto de mim** (GPS do aparelho) com raio de 2, 5, 10, 25 ou 50 km. Escolhendo um município, o mapa mostra quem está num raio a partir do centro dele. Pontos agrupados quando estão juntos; tocar num ponto abre o cartão com avaliação, distância, "Ver perfil" e "WhatsApp" (ou "Orçamento"). Lista ao lado, ordenada por distância quando "Perto de mim" está ligado. Atualiza sozinho a cada 30 s.
- **Privacidade:** no mapa público o ponto é aproximado (~1 km). A distância mostrada é calculada no servidor com a posição real.
- **Painel (`/admin/profissionais/online`, menu "Profissionais: online agora (mapa)"):** ponto ao vivo (~110 m), verde = sinal até 3 min, laranja = sinal fraco (pode cair em breve), há quanto tempo está disponível, precisão do GPS, código IBGE do município. Números: online agora, verificados online, sinal fraco, quantos ficaram disponíveis hoje, sessões e tempo médio. Tabelas por área, estado e município. Atualiza a cada 20 s. Cartão "Profissionais online agora" no Painel principal. Consulta auditada.
- **Cadastro:** o endereço do profissional já segue o formulário IBGE (UF com código de 2 dígitos, município com código de 7 dígitos, região, bairro e GPS validado contra o município), o mesmo padrão do Cultura.
- **Produção:** defina `VITE_MAP_STYLE_URL` no profissionais-web (os tiles do OpenStreetMap são só para desenvolvimento).


## Situação: online, em atendimento e off-line

- 🟢 **Online:** ligou "Estou disponível", está com sinal e livre.
- 🟡 **Em atendimento:** está online, mas ocupado. O profissional toca em **Em atendimento** na faixa verde (ela fica amarela) e depois em **Terminei, estou livre**. Também fica amarelo sozinho quando tem um serviço aceito com horário marcado acontecendo agora.
- 🔴 **Off-line:** não está com "Estou disponível" ligado (ou ficou sem sinal por 10 min).
- **Busca por estado ou cidade (`/por-cidade`, no menu):** escolha o estado e, se quiser, a cidade (lista do IBGE), a área/serviço e um nome. A lista vem em blocos: primeiro os online, depois os em atendimento, depois os off-line, cada bloco com o total. Dá para filtrar por situação e ir para o mapa da mesma cidade. Considera a cidade do cadastro do profissional. Atualiza a cada minuto.
- A bolinha aparece também nos cartões da busca normal, no perfil e nos mapas (público e painel).


## Mapa e lista com as 3 situações (cliente)

- O mapa (`/mapa`, menu "Mapa dos profissionais") mostra agora **online** (verde), **indisponível** (amarelo: online, mas em atendimento) e **off-line** (vermelho). Botões no topo ligam e desligam cada situação, com o total de cada uma.
- No celular há as abas **Mapa** e **Lista**; no computador a lista fica ao lado, em blocos: online, indisponível, off-line (por distância quando "Perto de mim" está ligado).
- Posição: online/indisponível = ao vivo, aproximada em ~1 km. Off-line = região do cadastro numa grade de ~2 km, ou o centro da cidade quando não tem GPS cadastrado. O cartão do off-line avisa isso e mostra quando ele esteve ativo.
- Até 500 online/indisponíveis e 300 off-line por consulta (os mais bem avaliados); para ver mais, aproxime a busca por cidade ou raio. A lista completa por estado/cidade fica em `/por-cidade`.


## Currículo e linha do tempo

- **Painel → Currículo (`/painel/curriculo`):**
  - **Certificados e cursos:** tipo (certificado de curso, certificação, diploma, curso técnico, NR, prêmio), nome, instituição, mês/ano, carga horária, validade (NR vence), código de validação, descrição e **foto do certificado** (o site pede para cobrir CPF/RG). Até 60.
  - **Vida profissional:** empregado, autônomo, empresa/MEI, bico, aprendiz, voluntário ou estudo; cargo/curso, empresa/escola, cidade (IBGE), início, fim ou "ainda faço isso", o que fazia. Até 40.
  - Ao lado, a própria linha do tempo, com o botão de ocultar um serviço do público.
- **Perfil público:** resumo ("X anos de profissão · Y serviços feitos aqui · Z certificados"), seções **Experiência**, **Certificados e cursos** (foto ampliável; selo "Conferido pela equipe") e **Linha do tempo** com filtros Tudo / Na plataforma / Vida profissional / Certificados.
- **Cada serviço feito na plataforma entra sozinho na linha do tempo** quando o cliente confirma que foi feito: nome do serviço, cidade, data, nota e comentário da avaliação. Marcos automáticos: primeiro serviço, 10, 25, 50, 100… Nunca aparecem nome do cliente, endereço ou valor.
- **Moderação (`/admin/profissionais`):** bloco "Certificados e cursos" para marcar como conferido (auditado).
