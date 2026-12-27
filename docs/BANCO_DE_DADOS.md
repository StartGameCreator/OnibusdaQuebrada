# Banco de dados — Fase 1

Tabelas das fases seguintes (mensagens, ocorrências, publicidade, rádio etc.) serão criadas nas respectivas fases.

```mermaid
erDiagram
  users ||--o{ role_user : tem
  roles ||--o{ role_user : ""
  roles ||--o{ permission_role : ""
  permissions ||--o{ permission_role : ""
  states ||--o{ municipalities : ""
  municipalities ||--o{ administrative_regions : ""
  administrative_regions ||--o{ neighborhoods : ""
  municipalities ||--o{ neighborhoods : ""
  companies ||--o{ company_members : ""
  users ||--o{ company_members : ""
  companies }o--o{ municipalities : company_municipality
  companies ||--o{ vehicles : ""
  vehicles ||--o{ vehicle_assignments : ""
  users ||--o{ vehicle_assignments : ""
  companies ||--o{ transit_lines : opera
  transit_lines ||--o{ line_variants : sentidos
  municipalities ||--o{ transit_lines : ""
  municipalities ||--o{ terminals : ""
  municipalities ||--o{ bus_stops : ""
  line_variants ||--o{ schedules : ""
  service_calendars ||--o{ schedules : ""
  users ||--o{ operational_sessions : ""
  vehicles ||--o{ operational_sessions : ""
  line_variants ||--o{ operational_sessions : ""
  operational_sessions ||--o{ vehicle_position_history : ""
  users ||--o{ audit_logs : ""
  line_variants ||--o{ route_stops : ""
  bus_stops ||--o{ route_stops : ""
  bus_stops ||--o{ stop_waits : ""
  users ||--o{ occurrences : relata
  operational_sessions ||--o{ occurrences : ""
  occurrences ||--o{ occurrence_votes : ""
  companies ||--o{ conversations : ""
  users ||--o{ conversations : motorista
  conversations ||--o{ messages : ""
  operational_sessions ||--o{ terminal_visits : ""
  terminals ||--o{ terminal_visits : ""
  operational_sessions ||--o{ trips : ""
  terminals ||--o{ trips : "origem/destino"
  operational_sessions ||--o{ onboard_checkins : ""
  users ||--o{ occurrence_votes : ""
  occurrences ||--o{ occurrence_attachments : fotos
  chat_rooms ||--o{ chat_room_members : ""
  users ||--o{ chat_room_members : ""
  chat_rooms ||--o{ chat_messages : ""
  chat_messages ||--o{ message_attachments : ""
  chat_messages ||--o{ message_reports : ""
  users ||--o{ user_blocks : ""
  users ||--o| advertisers : ""
  advertisers ||--o{ advertising_campaigns : ""
  advertising_plans ||--o{ advertising_campaigns : ""
  advertising_campaigns ||--o{ advertising_creatives : ""
  advertising_creatives ||--o{ advertising_impressions : "por dia"
  advertising_creatives ||--o{ advertising_clicks : "por dia"
  advertisers ||--o{ subscriptions : ""
  subscriptions ||--o{ invoices : ""
  invoices ||--o{ payments : ""
  vehicles ||--o{ tracker_devices : ""
  radio_stations ||--o{ radio_programs : ""
  radio_stations ||--o{ radio_health_events : ""
  radio_chat_rooms ||--o{ radio_chat_messages : ""
  users ||--o| radio_chat_profiles : apelido
  users ||--o{ radio_chat_messages : ""
  radio_chat_messages ||--o{ radio_chat_reports : ""
  news_categories ||--o{ news_articles : ""
  users ||--o{ news_articles : "autor"
  municipalities ||--o{ news_articles : ""
  news_articles ||--o{ news_article_views : "por dia"
  users ||--o{ news_tips : "leitor"
  municipalities ||--o{ radio_listen_sessions : "aprox."
  administrative_regions ||--o{ radio_listen_sessions : "aprox."
  radio_programs ||--o{ radio_listen_sessions : "no ar"
```

### Gambiras da Quebrada (migração 000027)
- `gambira_categories` (seed `GambirasSeeder`), `gambira_profiles` (18+ declarado, nota, negócios, suspensão), `gambira_listings` (venda/troca/doação/serviço, estado, entrega, local aproximado, status com análise, subir/expirar), `gambira_photos` (WebP), `gambira_chats` (por anúncio e comprador; lido até, negócio fechado), `gambira_messages` (texto criptografado, proposta de preço, proposta de troca, avisos do sistema), `gambira_reviews`, `gambira_favorites`, `gambira_reports` (com evidência do chat).

### Carangos da Quebrada (migração 000028)
- `car_brands` (seed `CarangosSeeder`; tipos que cada marca faz, populares), `car_advertisers` (particular ou revenda; CNPJ com dígito verificado e conferência da moderação, telefone criptografado, endereço/horário públicos só da revenda conferida, 18+ declarado, suspensão), `car_listings` (tipo, 0 km/usado, marca/modelo/versão, anos, km, combustível, câmbio, carroceria, cor, portas, cilindrada, placa criptografada + hash HMAC + final público, preço, troca/financiamento, itens e histórico em listas fechadas, código FIPE opcional, local arredondado, status com análise e motivos, destaque, expiração), `car_photos` (WebP 400/800/1600), `car_leads` (formulário com proposta, veículo na troca e interesse em financiar; cliques no WhatsApp), `car_favorites`, `car_reports`.

### Agenda dos Antigos (migração 000029)
- `car_events` (tipo, título, chamada, texto, temas em lista fechada, início/fim, lugar e endereço públicos, cidade/RA, ponto, entrada grátis/observação, aceita expositores, organizador e link oficial https, status pending/published/rejected/cancelled com motivos, destaque, contagem de "Vou" e visualizações), `car_event_photos` (WebP), `car_event_updates` (novidade, mudança, cancelamento), `car_event_rsvps` (quem vai e se vai expor), `car_event_reports`.

### Migração 000037
- `pro_profiles`: `is_available`, `available_since`, `live_lat`, `live_lng`, `live_accuracy_m`, `live_at` (só enquanto disponível; apagados ao ficar indisponível), índice (is_available, live_at).
- `pro_availability_sessions` (perfil, início, fim, motivo do fim, número de atualizações). Sem trilha de posições.

### Migração 000036
- `pro_profiles`: `neighborhood`, `lat`, `lng` (3 casas, ~110 m), `geo_source`, `geo_updated_at`, índice (status, lat, lng). Coordenadas ocultas na API pública.
- `pro_requests`: `lat`, `lng` opcionais do local do serviço (mesma precisão, ocultos).

### Migração 000035 (Profissionais da Quebrada)
- `pro_categories` (área/serviço, ícone, conselho exigido, créditos por pedido, perguntas do pedido), `pro_plans` (preço e limites, só no banco), `pro_profiles` (perfil, cidade/região/raio, WhatsApp criptografado, HMAC e 4 últimos dígitos do documento, situação do selo, nota, serviços feitos, tempo de resposta, plano, créditos), `pro_profile_category`.
- `pro_media` (avatar, capa, portfólio, fotos do pedido; WebP), `pro_licenses` (conselho, UF, número único, situação), `pro_verification_files` (arquivo privado de conferência, apagado após a decisão).
- `pro_services` (preço fixo/"a partir de", unidade, duração, agenda online), `pro_availability` (janelas semanais), `pro_time_off`.
- `pro_requests` (pedido de orçamento: serviço, detalhes, respostas, cidade/região/bairro, urgência, orçamento, limite e contagem de propostas, validade), `pro_quotes` (proposta: mensagem, preço e tipo, início, duração, situação, forma de cobrança e créditos gastos, tempo de resposta).
- `pro_orders` (contratação: origem, serviço/pedido/proposta, preço combinado, horário, endereço criptografado, situação e confirmações), `pro_reviews` (uma por contratação, critérios, resposta, visibilidade).
- `pro_threads` e `pro_messages` (conversa do marketplace), `pro_favorites`, `pro_reports` (com cópia do conteúdo).
- Cobrança: `pro_credit_packages`, `pro_credit_entries` (extrato), `pro_subscriptions` (ativação manual com nota), `pro_sponsorships` (destaque pago com exibições e cliques), `pro_settings` (cobrança ligada, propostas por pedido, validade, vagas de patrocinado, devolução, contato).

### Migração 000034
- `culture_credentials` (perfil, tipo, título, instituição, ano/mês, nível ou colocação, código de validação, link, descrição, foto do documento em `culture_media` com papel `document`, ordem, conferido em/por).
- `culture_activities` (perfil, tipo, título, onde/com quem, função, local, município, início e fim em ano/mês, atual, descrição, link, ordem).

### Migração 000033
- `culture_news_sources` (nome, feed e hash único, site, esfera, UF, município, segmento, palavras para incluir/descartar, intervalo, ativa, situação, último erro, falhas seguidas, últimas leituras, próxima leitura, ETag, Last-Modified, total de itens, quem cadastrou).
- `culture_news_items` (fonte, hash do guid único por fonte, título, resumo curto, link, categorias, data, visível/oculta com motivo e quem ocultou, cliques).

### Migração 000032
- `states.region_code` e `states.region_name` (região do IBGE: N, NE, CO, SE, S), preenchidos pelo `geo:ibge`.
- `culture_profiles.lat`, `lng` (decimal 8,5, gravados com 2 casas, ~1 km), `geo_source` (gps | pin), `geo_consent_at`; índice (status, lat, lng). Só com consentimento; nunca saem na API pública.

### Migração 000031
- `municipalities.uf` (sigla do estado, preenchida a partir de `states` e mantida pelo model). Corrige consultas dos portais que já usavam esse campo.
- `culture_profiles`: `segment` (principal), `segments` (até 4, lista oficial PNAB/MinC), `occupations` (até 4 atuações extras); `kind` passa a ter 20 caracteres; `culture_projects.area` usa os mesmos segmentos.

### Cultura da Quebrada (migração 000030)
- `culture_members` (participante 16+, faixa de idade, cidade, suspensão), `culture_profiles` (perfil de artista: linguagem, nome, @endereço, bio, gêneros/técnicas, formação, cidade/RA, aceita show + cachê "a partir de"/até + observação, foto/capa, verificado, contadores), `culture_links` (redes e plataformas, destaque do player), `culture_media` (imagens WebP de perfil, post, show e grupo), `culture_posts` (mural ou grupo; tipo, texto, obra, link da plataforma, show), `culture_likes`, `culture_comments`, `culture_follows`, `culture_groups` e `culture_group_members` (aberto/fechado, papéis e status), `culture_shows` e `culture_show_rsvps`, `culture_bookings` (pedido de show com contato criptografado e resposta/proposta do artista), `culture_reports` (com cópia do conteúdo), `culture_projects` (projeto de incentivo: textos, orçamento, cronograma, equipe, checklist, total), `culture_service_plans` (planos da assessoria; preço no banco), `culture_advisories` (pedido, responsável, etapa, orçamento do serviço), `culture_project_notes` (internas ou compartilhadas).

### Imóveis da Quebrada (migração 000026)
- `property_advertisers` (1 por usuário: proprietário/corretor/imobiliária, CRECI e conferência, telefone criptografado, suspensão), `properties` (anúncio, valores em centavos, endereço, lat/lng, status, expiração, destaque, contadores), `property_photos` (WebP: larguras geradas, tamanhos, miniatura borrada; o original fica só até converter), `property_leads` (telefone criptografado; canal formulário/WhatsApp), `property_favorites`, `property_reports`.

### Messenger (migração 000025)
- `messenger_profiles` (1 por usuário: nome, título, cidade, faixa de idade, opções de presença, suspensão), `messenger_connections` (par único, pending/accepted/declined), `messenger_conversations` (1:1, par único, `has_teen`), `messenger_messages` (texto criptografado; `deleted_at`; texto zerado após 30 dias), `messenger_conversation_states` (lida até, arquivada, silenciada, limpa) e `messenger_reports` (evidência copiada).

### Saúde do Sistema (migração 000024)
- `system_health_snapshots`: série por minuto das métricas principais e do estado geral (14 dias).
- `system_health_events`: mudanças de estado de cada verificação (90 dias).

### Audiência da rádio (migração 000023)
- `radio_listen_sessions`: uma linha por "play", id UUID do aparelho; origem, plataforma, aparelho, chegada, flag de conta logada, consentimento, `geo_cell` (geohash) e município/RA aproximados. Sem `user_id`, IP ou coordenadas. Apagadas após 30 dias.
- `radio_audience_hourly`, `radio_audience_peaks`, `radio_audience_geo_daily`, `radio_audience_programs`: agregados recalculáveis (rollup idempotente), mantidos.

## Pontos importantes
- `vehicles`: únicos por `(company_id, fleet_number)` e por `plate` global.
- `operational_sessions`: coluna gerada `active_vehicle_key` única impede duas sessões ativas no mesmo veículo; idem `active_user_key` por usuário.
- `vehicle_position_history`: `lat/lng DECIMAL(10,7)`, índice `(operational_session_id, recorded_at)`; (no desenho antigo em MySQL havia coluna `location POINT SRID 4326`; no PostgreSQL, usar PostGIS quando houver consulta espacial) com índice espacial (criada só quando o driver é MySQL).
- Dados oficiais: `transit_lines` e `schedules` têm `source`, `source_reference`, `source_updated_at`, `validation_status` (`pending`, `validated`, `rejected`).
- `is_demo` em empresas, veículos e linhas.
- `stop_waits`: aguardo anônimo (`device_hash` = HMAC do identificador aleatório do aparelho), um por aparelho, expira em 20 min. Só exposto como contagem agregada.
- `occurrences`: `status` pending → confirmed (2 confirmações) / official (fiscal/admin) / dismissed / resolved / expired; validade por categoria; `reported_by` nunca é exposto publicamente.
- Retenção: histórico de posições é apagado após `ONIBUS_POSITION_HISTORY_RETENTION_DAYS` (padrão 180) por tarefa agendada.

- Fase 3: `chat_rooms` (`type` direct/company/official/line/terminal/city; `direct_key` único "menor:maior" para conversa direta), anexos em `message_attachments` com caminho privado; `users.chat_suspended_until`.
- Fase 4: `advertising_impressions`/`advertising_clicks` guardam só o total diário por peça e espaço (coluna `total`). `payments.provider_ref` é único para idempotência do webhook. `advertisers.document` só aparece para a equipe comercial.
- Fase 5: `marketplace_integrations.api_key` com cast `encrypted`; `marketplace_clicks` agregados por dia e destino.
- Fase 6: `tracker_devices.token_hash` (SHA-256, único); o token em texto só é mostrado na criação/rotação.

- Rádio: `radio_stations.azuracast_api_key` com cast `encrypted`; `health_status` (unknown/online/offline/unreachable), `offline_since`, `last_recovery_at`. `radio_chat_profiles.nickname` único (comparação sem maiúsculas); só guarda `age_confirmed_at`, nunca a data de nascimento. `radio_chat_messages` apagadas após 90 dias.

- Reuniões: `google_accounts` (1 por usuário, tokens criptografados), `meetings` (evento e link do Meet, pauta, ata com `notes_version`, resumo), `meeting_participants` (resposta e entrada), `meeting_tasks`.
- IA: `ai_credentials` (1 por usuário; `refresh_token`, `access_token` e `api_key` criptografados), `ai_requests` (ação, modelo, tokens; sem texto); `news_articles.ai_assisted`.
- Notícias: `format` (article/video), `video_provider` + `video_ref` (nunca o HTML do iframe), `video_is_live`, `carousel_order`; `news_articles.slug` único e estável após publicar; `body` em Markdown restrito; soft delete; `news_article_views` só com total diário (sem leitor); `news_tips` visíveis só para a redação, e-mail do leitor só com `contact_allowed`.

O script SQL de referência (`database/schema/pgsql-schema.sql`) será gerado com `php artisan schema:dump` após a primeira instalação — pendência registrada.


### Migração 000038
`pro_profiles`: `socials` (JSON `{plataforma: url https}`, só plataformas de `ProCatalog::SOCIALS`, host validado) e `whatsapp_clicks` (contador, sem IP gravado; deduplicação 1 h em cache). `show_whatsapp` passa a ser `true` sempre que há número.

### Migração 000039
`pro_profiles`: `busy_since` (timestamp, "Em atendimento"), `busy_order_id` (FK `pro_orders`, null on delete). `pro_availability_sessions`: `busy_minutes`.

### Migração 000040
`pro_credentials` (certificados; `media_id` → `pro_media`, `verified_at/by`), `pro_experiences` (vida profissional; `municipality_id` IBGE) e `pro_orders.in_history` (bool, padrão verdadeiro).

### Migração 000041
`courses` (slug, título, área do Profissionais, nível, professor, status draft/published/archived, destaque, ordem, visitas), `course_lessons` (módulo, título, provider youtube/youtube_playlist/facebook, ref, minutos, posição) e `course_progress` (usuário × aula assistida).

### Migração 000042
`course_lessons.content` (longText, Markdown restrito) e `provider`/`ref` passam a aceitar nulo (aula só de leitura).

### Migração 000043 (Eventos)
`ev_partners` (fotógrafo/produtor, status pending/approved/rejected/suspended), `ev_events` (agenda), `ev_coverages` (reportagem, vídeo, contadores), `ev_media` (WebP; `hidden_at` para remoção/moderação; curtidas, downloads, marcações), `ev_photo_tags` ("Me achei!"), `ev_removals` (contato criptografado, hash do IP), `ev_likes`, `ev_comments`.

### Migração 000044 (Política)
`news_categories.portal`, `news_articles.portal` + `state_uf` + `geo_scope` (com índices por portal), `news_tips.portal`. Preenche a UF das matérias que já têm município e cria 9 editorias do portal de política (`pol-municipios`, `pol-estados`, `pol-congresso`, `pol-governo-federal`, `pol-justica`, `pol-eleicoes`, `pol-fiscalize`, `pol-entrevistas`, `pol-opiniao`).

### Migração 000045 (Motorista da Quebrada)
- `ride_drivers`: um por usuário; cidade base (IBGE), situação (draft|pending|approved|rejected|suspended), formas de pagamento aceitas, chave Pix (`encrypted`), Mercado Pago (status, user_id, tokens `encrypted`, expiração), disponibilidade (`is_online`, `live_lat/lng/heading/accuracy`, `live_at`, veículo do dia, corrida atual) e reputação.
- `ride_vehicles`: tipo (car|moto|van|utility|truck), placa (antiga ou Mercosul), marca, modelo, cor, ano, lugares, nota de carga, categorias atendidas (car|moto|delivery|xl|freight) e situação da conferência.
- `ride_driver_docs`: CNH com EAR, CRLV (por veículo), antecedentes e selfie no disco privado `local` (antecedentes e selfie apagados após a aprovação).
- `ride_tariffs`: tabela de cada motorista por categoria, em centavos (bandeirada, km, minuto, mínima, ajudante).
- `rides`: passageiro, motorista, veículo, categoria, status, origem/destino, distância, duração, polyline, fonte da rota (google|estimate), preço, desconto, valor final, promoção, forma de pagamento, recado, dados da entrega (`text` com `encrypted:array`), ajudantes, PIN, prazo para aceitar e horários de cada etapa; `share_token` para acompanhamento.
- `ride_messages` (chat da corrida), `ride_ratings` (uma por lado), `ride_promos` (cupom de loja ou desconto), `ride_promo_drivers` (adesão do motorista), `ride_coupons` (cupom liberado ao passageiro).

### Migração 000046 (padrão PostgreSQL)
- Cria a extensão `unaccent` (só quando o banco é PostgreSQL), usada pela busca de texto `whereLikeText`.
- Banco padrão: PostgreSQL 16+ (ADR-061). Booleanos são `boolean` de verdade, JSON é `json`, `id()` vira `bigserial`.

### Migração 000047 (índices das chaves estrangeiras)
- `ForeignKeyIndexer::run()` cria índice para toda FK sem índice (o PostgreSQL não cria sozinho). As migrações seguintes chamam o mesmo utilitário para as tabelas que criam.

### Migrações 000048–000050 (Marceneiros da Quebrada, ADR-063)
Medidas em milímetros (inteiros), dinheiro em centavos, percentuais em pontos-base (100 = 1%). Dados sensíveis com cast `encrypted`.
- **000048 — fundação (fase 1):** `mc_settings` (regras comerciais chave/valor), `mc_plans`, `mc_specialties`, `mc_workshops` (tenant: tipo, slug, documento/telefones/endereço criptografados + documento mascarado, cidade IBGE, ponto arredondado, raio e cidades atendidas, situação draft|pending|active|suspended, nota, destaque, plano), `mc_workshop_specialty`, `mc_workshop_members` (papel, convite por hash SHA-256 com validade), `mc_professional_profiles`, `mc_services`, `mc_portfolios`, `mc_portfolio_media` (WebP em vários tamanhos ou vídeo por link), `mc_customers` (CRM por empresa), `mc_quote_requests`, `mc_availability`, `mc_visits` (endereço criptografado), `mc_conversations`, `mc_messages`.
- **000049 — engenharia (fases 2–3):** `mc_suppliers`, `mc_material_colors`, `mc_materials`, `mc_material_prices`, `mc_hardware`, `mc_hardware_rules`, `mc_furniture_templates`, `mc_parametric_rules`, `mc_projects` (15 estados, preliminar, checklist de validação), `mc_project_versions` (snapshot), `mc_project_requirements` (origem, confiança, validação), `mc_project_dimensions`, `mc_project_modules`, `mc_project_components`, `mc_project_materials`, `mc_project_hardware`, `mc_project_assemblies` (grafo de montagem), `mc_cutting_plans`, `mc_material_offcuts`, `mc_cutting_sheets`, `mc_cutting_pieces`, `mc_assembly_steps`, `mc_technical_documents`, `mc_ai_requests`, `mc_ai_usage`.
- **000050 — comércio e gestão (fases 4–5):** `mc_quotes` (versionado, snapshot de preço), `mc_quote_items`, `mc_digital_products`, `mc_orders` (um vendedor por pedido), `mc_order_items`, `mc_production_orders` (etapa do Kanban), `mc_payment_accounts` (OAuth do Mercado Pago por empresa, tokens criptografados), `mc_payments` (`idempotency_key` única), `mc_payment_webhooks` (`request_id` único), `mc_commissions`, `mc_refunds`, `mc_subscriptions`, `mc_reviews` (uma por pedido), `mc_warranties`, `mc_rfqs`, `mc_rfq_responses`, `mc_inventory`, `mc_inventory_movements`, `mc_financial_transactions`.

### Migração 000051 (Marceneiros — produção, ADR-065)
- `mc_hardware.engine_key` + índice (`workshop_id`, `engine_key`): liga a ferragem do catálogo à chave do motor (ex.: `dobradica_35`).
- `mc_projects.material_choices` (json): chapa por uso (`carcass_18`, `front_18`, `back_6`…) e fita por espessura.
- `mc_cutting_plans`: `summary` (json por material, heurística, erros), `finalized_at`, `finalized_by_user_id`, índice (`project_version_id`, `status`).
- `mc_material_offcuts`: índice (`workshop_id`, `material_id`, `status`).

### Migração 000052 (Marceneiros — montagem e gestão, ADR-067)
- `mc_visits.kind` (`technical` | `assembly`, padrão `technical`) e `mc_visits.order_id` (FK `mc_orders`, nula) + índices das FKs.
- Índices `mc_production_orders` (`workshop_id`, `stage`, `position`) para o Kanban e `mc_financial_transactions` (`workshop_id`, `status`, `due_on`) para contas em aberto e fluxo de caixa.

### Migração 000053 (Marceneiros — fornecedores, digitais e planos, ADR-068)
- `mc_suppliers`: `kinds` (json), `contact_phone` (criptografado), `contact_email`, `website`, `review_note`.
- `mc_rfqs`: `code` (único), `title`, `kinds`, `supplier_ids` (convite direto), `uf`, `notes`, `created_by_user_id`, `winner_response_id` (FK `mc_rfq_responses`), `received_at`, `payable_id` (FK `mc_financial_transactions`), índice (`status`, `closes_at`).
- `mc_rfq_responses`: `status` (submitted | accepted | declined | withdrawn), `notes`, `user_id`.
- `mc_digital_products`: `project_id`, `package` (json congelado), `cover_path`, `license_terms`, `commission_bp`, índice (`status`, `created_at`).
- `mc_orders`: `digital_product_id`, `commission_bp`, `downloaded_at`.
- `mc_workshops`: `plan_expires_at`, `plan_requested_slug`. `mc_subscriptions`: `source`, `note`, `created_by_user_id`, índice (`status`, `ends_at`).

### Migração 000054 (Marceneiros — publicidade e WhatsApp, ADR-069)
- Linhas em `advertising_placements`: `marceneiro_banner`, `marceneiro_fornecedores` (também no `AdvertisingSeeder`).
- `mc_notification_prefs`: `user_id` (único), `whatsapp_opt_in`, `whatsapp_phone` (criptografado), `whatsapp_opt_in_at`, `whatsapp_opt_out_at`, `events` (json).
- `mc_whatsapp_outbox`: `user_id`, `event`, `template`, `params`, `status` (queued | sent | failed), `attempts`, `provider`, `provider_message_id`, `error`, `sent_at`; índice (`status`, `id`).

### Migração 000055 (Marceneiros — cobrança de segundo nível, ADR-070)
- `mc_charge_rules`: `feature` (único), `enabled` (padrão falso), `payer` (workshop | customer), `price_cents` (nulo), `free_quota_month`, `notes`, `updated_by_user_id`. A migração cria as 8 regras desligadas.
- `mc_usage_events`: `feature`, `workshop_id`, `user_id`, `project_id`, `payer`, `mode` (free | quota | wallet | order), `amount_cents`, `status` (done | pending | billed | cancelled), `order_id`, `period` (AAAA-MM); índices por serviço/data, marcenaria/serviço/mês, pessoa/serviço/mês e projeto/situação.
- `mc_wallets` (`owner_type` workshop | user, `owner_id`, `balance_cents`, único por dono) e `mc_wallet_entries` (`delta_cents`, `balance_after_cents`, `reason` topup | usage | adjust | refund, `usage_event_id`, `note`, `created_by_user_id`).

### Migração 000056 (Marceneiros — cobranças da plataforma, ADR-071)
- `mc_platform_charges`: `reference` (única, `plat_…` = external_reference no Mercado Pago), `kind` (wallet_topup | plan), `owner_type`/`owner_id`, `plan_id`, `periods`, `amount_cents`, `status` (pending | approved | rejected | refunded | cancelled), `preference_id`, `provider_payment_id`, `provider_data`, `approved_at`, `created_by_user_id`; índice (`owner_type`, `owner_id`, `status`).

### Migração 000057 (Marceneiros — tutorial, ADR-072)
- `mc_user_tours`: `user_id`, `tour`, `status` (done | skipped), `version`; único (`user_id`, `tour`).

### Migração 000058 (Marceneiros — ERP fundação, ADR-073)
- `mc_branches`: `workshop_id`, `name`, `code` (único por marcenaria), `document`/`address`/`phone` criptografados, `document_masked`, `municipality_id`, `is_main`, `active`.
- `mc_warehouses`: `workshop_id`, `branch_id`, `name`, `code` (único por marcenaria), `kind` (general | sheets | offcuts | showroom | vehicle), `is_default`, `active`.
- `mc_role_profiles`: `workshop_id`, `name` (único por marcenaria), `description`, `permissions` (json).
- Colunas: `mc_workshop_members.profile_id` (nulo ao apagar o perfil) e `branch_ids`; `mc_plans.modules`; `mc_workshops.module_overrides`; `mc_orders.channel` (padrão `marketplace`), `branch_id`, `seller_user_id` + índices (`workshop_id`, `paid_at`) e (`workshop_id`, `channel`); `mc_inventory.warehouse_id`.
- Dados: cria Matriz (MAT) e Depósito principal (DEP) para cada marcenaria existente e liga o estoque ao DEP.

### Migração 000059 (Marceneiros — PDV, produtos e caixa, ADR-074)
- `mc_price_tables`: `workshop_id`, `name` (único), `kind` (retail, wholesale, resale, partner, consumer, marketplace, promo, other), `is_default`, `active`, `valid_from`, `valid_until`.
- `mc_products`: `workshop_id`, `sku` (único), `barcode`, `plu`, `kind` (good, service, sheet, furniture, digital), `name`, `description`, `category`, `subcategory`, `brand`, `manufacturer`, `vendor_name`, `unit`, `material_id`, `hardware_id`, `length_mm`, `width_mm`, `thickness_mm`, `weight_g`, `color`, `texture`, `cost_cents`, `avg_cost_cents`, `price_cents`, `price_m2_cents`, `min_stock`, `max_stock`, `location`, `fiscal` (json), `photo_media_id`, `track_stock`, `weighable`, `pos_visible`, `active`.
- `mc_product_prices`: `price_table_id`, `product_id` (únicos juntos), `price_cents`.
- `mc_cash_registers`: `workshop_id`, `branch_id`, `warehouse_id`, `name`, `code` (único), `active`.
- `mc_cash_sessions`: `register_id`, abertura (`opened_by`, `opened_at`, `opening_cents`), fechamento (`closed_by`, `closed_at`, `expected_cents`, `counted_cents`, `difference_cents`, `count_detail`, `summary`, `justification`), `status`; índice único parcial `mc_cash_sessions_one_open` (um turno aberto por caixa).
- `mc_cash_movements` (imutável): `session_id`, `kind` (opening, sale, change, supply, withdrawal, transfer_out, transfer_in, refund…), `method`, `amount_cents` (com sinal), `user_id`, `sale_id`, `related_session_id`, `note`, `created_at`.
- `mc_pos_sales`: `code` (PDV-000001, único por marcenaria), `client_uuid` (único — idempotência), filial, caixa, turno, cliente, tabela, vendedor, operador, `status` (completed, suspended, cancelled, discarded), totais (`gross`, `subtotal`, `discount`, `surcharge`, `total`, `paid`, `change`, `receivable`, `cost`), `draft` (venda suspensa), `offline`, `offline_created_at`, `sync_warnings`, cancelamento (quem, quando, motivo).
- `mc_pos_sale_items`: `kind` (product, cut_piece, offcut, custom), descrição, unidade, quantidade, preços, desconto, custo, `spec` (medidas, cortes, fita, política da peça cortada), `cut_status` (fila de corte).
- `mc_pos_payments`: `method`, `amount_cents`, `status` (confirmed, scheduled, refunded, cancelled), `confirmation` (operator | receivable | api), `installments`, `auth_code`, `provider`, `provider_ref`, `confirmed_by`.
- Colunas: `mc_financial_transactions.pos_sale_id` e `installment_number`; `mc_workshops.pos_settings` (limite de desconto, preço de corte e fita, política de corte, balança, cupom, estoque negativo).

### Migração 000060 (Marceneiros — comercial: Mercado Pago no PDV, trocas, crédito, CRM, ADR-075)
- `mc_pos_charges`: `sale_client_uuid`, `sale_id`, `register_id`, `method` (pix_mp | point), `amount_cents`, `status` (pending, approved, needs_check, failed, cancelled, expired, refunded), `status_detail`, `external_reference` (único), `idempotency_key` (único), `mp_order_id` (único), `mp_payment_id`, `terminal_id`, `qr_code`, `qr_code_base64`, `ticket_url`, `approved_at`, `last_checked_at`, `refunded_at`, `created_by`.
- `mc_cash_registers.mp_terminal_id` (maquininha Point do caixa).
- `mc_vouchers`: `code` (único por marcenaria), `initial_cents`, `balance_cents`, `customer_id`, `expires_on`, `status` (active, used, cancelled), `origin_sale_id`, `created_by`.
- `mc_customer_credits` (imutável): `customer_id`, `amount_cents` (com sinal), `kind` (return, used, refund, manual), `pos_sale_id`, `note`, `user_id`, `created_at`.
- `mc_pos_returns`: `sale_id`, `refund_to` (cash, store_credit, voucher), `amount_cents`, `reason`, `session_id`, `voucher_id`, `user_id`, `items` (json), `created_at`; `mc_pos_sale_items.returned_quantity`; `mc_pos_payments.charge_id` e `voucher_id`.
- `mc_customers`: `person_type` (pf | pj), `document` (criptografado), `document_masked`, `address` (criptografado), `contact_name`, `preferences` (json).
- `mc_crm_pipelines` (`name` único por marcenaria, `is_default`, `position`), `mc_crm_stages` (`pipeline_id`, `name`, `kind` open/won/lost, `position`), `mc_crm_deals` (`pipeline_id`, `stage_id`, `customer_id`, `quote_request_id`, `project_id`, `title`, `value_cents`, `source`, `owner_user_id`, `expected_close_on`, `lost_reason`, `position`, `closed_at`), `mc_crm_activities` (`deal_id`, `customer_id`, `kind`, `body`, `due_at`, `done_at`, `user_id`).

### Migração 000061 (Marceneiros — estoque e compras, ADR-076)
- `mc_sheets`: `code` (CH-, único por marcenaria), `material_id`, fabricante, cor, espessura/comprimento/largura, `grain`, `lot`, `cost_cents`, `consumed_cost_cents`, `warehouse_id`, `location`, `status` (available, reserved, cutting, partial, offcuts, consumed, damaged, discarded), `reserved_project_id`/`reserved_by`/`reserved_at`, `cutting_sheet_id`, `receipt_id`, `notes`. `mc_sheet_events` (imutável): `sheet_id` ou `offcut_id`, `kind`, `from_status`, `to_status`, `project_id`, `from_warehouse_id`, `to_warehouse_id`, `note`, `user_id`, `created_at`.
- `mc_material_offcuts`: `code` (SB-), `grain`, `warehouse_id`, `cost_cents`, `condition` (good, marks, damaged), `source_project_id`, `source_sheet_id`, `used_plan_id`, `marketplace_listed`, `price_cents`, `discarded_at`, `discard_reason`. `mc_inventory.avg_cost_cents`.
- `mc_stock_counts` (`warehouse_id`, `status` open/closed, `note`, `opened_by`, `closed_by`, `closed_at`) e `mc_stock_count_items` (`count_id`, `inventory_id`, `expected`, `counted`).
- `mc_vendors`: `supplier_id` (ligação opcional ao fornecedor da plataforma), nome, `document` (criptografado), `document_masked`, `document_hash` (HMAC), contato, telefone e e-mail (criptografados), cidade, condições, prazo de entrega, `rating_sum`, `rating_count`, `active`. `mc_vendor_items` (`vendor_id`, `vendor_code` único por fornecedor, `item_type`, `item_id`, `conversion`). `mc_vendor_prices` (histórico: item, `unit_cost_cents`, `source`/`source_id`, `recorded_at`).
- `mc_purchase_orders`: `code` (PC-), `vendor_id`, `status` (draft, pending_approval, approved, sent, partial, received, cancelled), `total_cents`, `expected_on`, `installments`, `first_due_days`, `warehouse_id`, `notes`, `origin` (json), `created_by`, `approved_by`/`approved_at`, `sent_at`, `cancelled_at`. `mc_purchase_order_items` (`purchase_order_id`, item, descrição, unidade, `quantity`, `received_quantity`, `unit_cost_cents`, `total_cents`).
- `mc_purchase_receipts`: `code` (RC-), `purchase_order_id`, `vendor_id`, `warehouse_id`, `nfe_key` (indexada; repetida = recusada), `nfe_number`, `total_cents`, `rating_delivery`, `rating_quality`, `notes`, `received_by`, `received_at`. `mc_purchase_receipt_items` (`po_item_id`, item, `quantity`, `rejected_quantity`, `returned_quantity`, `unit_cost_cents`, `lot`, `note`). `mc_purchase_returns` (`receipt_id`, `amount_cents`, `reason`, `items` json).

### Migração 000062 (Marceneiros — PCP, qualidade, máquinas e rastreio, ADR-077)
- `mc_work_centers`: `branch_id`, `kind` (machine | station), `type` (McCatalog::MACHINE_TYPES), `name` (único por marcenaria), `manufacturer`, `model`, `serial`, `capacity_note`, `restrictions`, `hourly_cost_cents`, `power_kw`, `daily_minutes`, `status` (active, maintenance, inactive), `preventive_every_hours`, `integration_note`.
- `mc_maintenances`: `work_center_id`, `kind` (preventive | corrective), `status` (scheduled, done, cancelled), `due_on`, `done_at`, `description`, `cost_cents`, `downtime_minutes`, `user_id`.
- `mc_operation_types`: `key` (único por marcenaria), `name`, `stage` (Kanban), `piece_step`, `position`, `default_minutes`, `default_work_center_id`, `checklist` (json), `quality_kind`, `default_on`, `active`.
- `mc_production_orders`: `priority` (1–5), `planned_start`, `planned_end`, `released_at`, `released_by`.
- `mc_production_operations`: `production_order_id`, `operation_type_id`, `name`, `stage`, `piece_step`, `position`, `status` (pending, in_progress, paused, done, skipped), `assigned_user_id`, `work_center_id`, `planned_start`/`planned_end`, `started_at`/`finished_at`, `estimated_minutes`, `actual_minutes`, `checklist`, `depends_on`, `materials` (json), `notes`, `quality_kind`, `is_rework`, `nonconformity_id`. `mc_operation_events` (imutável): `operation_id`, `kind` (start, pause, resume, finish, reopen, skip), `user_id`, `note`, `at`.
- `mc_production_pieces`: `production_order_id`, `cutting_piece_id` (único por ordem), `uid` (PC-0000001, único por marcenaria), `component_code`, `name`, medidas, `material_id`, `sheet_id` (chapa física), `plan_sheet_index`, `last_step`, `status` (ok, nonconforming, scrapped). `mc_piece_events`: `piece_id`, `step` (único por peça), `operation_id`, `user_id`, `note`, `at`.
- `mc_quality_checklists` (`kind` único por marcenaria, `name`, `items`, `active`), `mc_quality_inspections` (imutável: `production_order_id`, `operation_id`, `piece_id`, `kind`, `results`, `passed`, `user_id`, `created_at`).
- `mc_nonconformities`: `code` (NC-), `production_order_id`, `operation_id`, `inspection_id`, `piece_id`, `cause` (McCatalog::NC_CAUSES), `severity`, `description`, `status` (open, rework, closed), `scrap_piece`, `material_cost_cents`, `labor_minutes`, `labor_cost_cents`, `extra_cost_cents`, `total_cost_cents`, `cost_complete`, `rework_operation_id`, `resolution`, `closed_by`, `closed_at`.
- `mc_production_photos`: `operation_id` ou `nonconformity_id`, `path` (disco local privado), `bytes`, `user_id`, `created_at`.

### Migração 000063 (Marceneiros — financeiro e conciliação, ADR-078)
- `mc_chart_accounts`: `code` (único por marcenaria), `name`, `dre_group` (revenue, deductions, cost, expense, financial, off), `legacy_category`, `active`. `mc_cost_centers`: `code`, `name`, `active`.
- `mc_fin_accounts`: `kind` (bank, cash, wallet, mercadopago, card), `name` (único), `bank_code`, `number_masked` (só os 4 últimos dígitos), `opening_balance_cents`, `opening_on`, `active`.
- `mc_fin_recurrences`: `kind`, `description`, `amount_cents`, `chart_account_id`, `cost_center_id`, `counterparty`, `frequency` (weekly, monthly, yearly), `next_on`, `ends_on`, `active`, `created_by`. `mc_fin_renegotiations`: `counterparty`, `original_ids`, `original_cents`, `new_total_cents`, `installments`, `note`, `user_id`.
- `mc_financial_transactions`: + `chart_account_id`, `cost_center_id`, `account_id`, `project_id`, `recurrence_id` (único com `due_on`), `renegotiation_id`, `competence_on`, `paid_principal_cents`, `document`, `notes`, `reversed_at`, `reversal_reason`; `status` passa a aceitar `partial`, `reversed` e `renegotiated`.
- `mc_fin_movements` (imutável): `account_id`, `transaction_id`, `transfer_group`, `direction` (in, out), `amount_cents`, `principal_cents`, `interest_cents`, `discount_cents`, `on`, `description`, `reversal_of_id`, `reversed`, `user_id`, `created_at`.
- `mc_bank_statements` (`account_id`, `source` ofx/csv/mercadopago, `filename`, `from_on`, `to_on`, `lines`, `duplicates`) e `mc_bank_statement_lines` (`fitid` único por conta, `posted_on`, `amount_cents` com sinal, `fee_cents`, `description`, `reference`, `status` unmatched/matched/ignored, `movement_id`, `transaction_id`).

### Migração 000085 (Mecânicos da Quebrada, ADR-102)
- Cadastro: `me_categories` (23 iniciais, ordem pelo painel), `me_cities` (página da cidade), `me_workshops` (slug único com cidade e UF; `status` draft/pending/reviewing/approved/rejected/suspended; documento, responsável e contatos privados criptografados; `document_hash` para achar repetido; `google_place_id`, `google_state` none/found/claimed/verified; `rules` json da agenda; apagada com `deleted_at`), `me_workshop_categories`, `me_members` (owner/manager/attendant, convite por e-mail).
- Conteúdo: `me_photos` (categoria, ordem, principal, `hidden` pela equipe), `me_videos` (só o código do YouTube), `me_services` (preço "a partir de" em centavos, opcional; duração; recursos que ocupa).
- Agenda: `me_resources`, `me_blocks`, `me_bookings` (código, `request_key` única, horários em UTC, dados do cliente criptografados, `sync_status` none/pending/synced/error/conflict), `me_booking_events` (histórico), `me_google_connections` (uma por oficina e finalidade, tokens criptografados), `me_google_busy` e `me_sync_logs` (60 dias).
- Reputação e uso: `me_reviews` (uma por pessoa e oficina, cinco notas, ligada ao agendamento quando houve), `me_reports` (cópia do conteúdo denunciado), `me_notifications` (canal e resultado do envio), `me_metrics` (soma do dia, sem pessoa).

### Migração 000088 (Delivery Food da Quebrada, ADR-107)
- Base: `dl_settings`, `dl_categories`, `dl_cities` (município atendido, rede de entregadores e valores), `dl_plans`, `dl_banners`.
- Loja: `dl_stores` (responsável e documento criptografados, regra de taxa, horários, pausa), `dl_store_category`, `dl_members` (função na loja), `dl_zones` (taxa ou recusa por bairro), `dl_sections`, `dl_products` (preço em centavos, estoque), `dl_option_groups` e `dl_options`.
- Pagamento: `dl_payment_accounts` (conta Mercado Pago de uma loja, tokens criptografados), `dl_payments`, `dl_payment_events` (aviso recebido, único por evento), `dl_commission_rules`, `dl_subscriptions`, `dl_ledger` (acerto com a loja, só lançamentos novos).
- Pedido: `dl_orders` (código, chave única por pessoa, valores, cópia da regra de comissão, contato e endereço criptografados), `dl_order_items` (cópia de nome, preço e opções), `dl_order_events` (quem mudou e quando), `dl_coupons`, `dl_coupon_uses`, `dl_promotions`.
- Entrega: `dl_couriers` (CPF criptografado, só a última posição), `dl_courier_docs` (arquivo privado, apagado após a decisão), `dl_store_couriers`, `dl_deliveries`, `dl_delivery_offers`.
- Relação: `dl_addresses`, `dl_reviews`, `dl_reports`, `dl_favorites`, `dl_loyalty`, `dl_tickets`, `dl_ticket_messages`, `dl_notices` (canal e resultado do envio), `dl_push`, `dl_metrics` (soma do dia, sem pessoa).

### Migração 000086 (TV da Quebrada, ADR-103)
- Conteúdo: `tv_categories` (canais, com `parent_id` nulo, e categorias; os seis canais pedidos entram na migração), `tv_people`, `tv_media` (provedor youtube/mp4/hls + referência, duração, responsável, base do direito e prazo; nunca o arquivo), `tv_programs` (`status` draft/review/rejected/published/unpublished, `publish_at`, classificação, destaque, patrocinador), `tv_program_people`, `tv_seasons`, `tv_episodes`. Programa avulso é um programa com um episódio.
- `tv_uploads` (000087): vídeo enviado pelo painel ao serviço externo: código no serviço, título, tamanhos, duração, situação (`uploading`, `processing`, `ready`, `failed`) e quem enviou. O arquivo nunca fica no nosso servidor.
- Exibição: `tv_slots` (grade em UTC, sem sobreposição) e `tv_streams` (ao vivo: `status`, `signal`, `fails`, `checked_at`).
- Site: `tv_banners`, `tv_blocks` (fileiras do início) e `tv_settings`.
- Pessoas e números: `tv_history` e `tv_watchlist` (só de quem entrou com a conta), `tv_metrics` e `tv_visits` (somas por dia e aparelho) e `tv_reports` (texto e contato criptografados).

### Migração 000084 (Botecos — expansão regional, ADR-101)
- `bt_cities`: município atendido, `slug` único (página `/{slug}`), nome curto, ordem e ligada/desligada. As quatro cidades iniciais entram na migração ou no `BotecosRegionSeeder`, se o município já existir.
- `bt_edition_cities`: cidades de cada edição; vazio = todas as ligadas. `bt_editions.municipality_id` fica, mas não é mais lido.
- `bt_page_views`: soma de visualizações por página e dia, sem dado do visitante.
- Colunas: `bt_places.neighborhood_id` (bairro da lista oficial), `bt_prizes.per_city` (um premiado por município), `bt_entries.final_city_position` (colocação no município, congelada no resultado). Editoria `gastronomia` em `news_categories`.

### Migração 000083 (Botecos da Quebrada, ADR-100)
- Guia: `bt_categories` (12 iniciais), `bt_plans` (preço só aqui; vazio = a definir), `bt_places` (slug único; `status` draft/pending/published/rejected/paused/suspended; `legal_name`, `responsible_name` e `email` criptografados; lat/lng; `hours` e `payments` json; `featured_until` e `featured_kind` paid/prize), `bt_place_photos` (facade/ambience/dish, `hidden` pela equipe), `bt_menu_items` (centavos; vazio = consulte), `bt_metrics` (visitas, WhatsApp, mapa e redes por dia; sem pessoa).
- Concurso: `bt_editions` (datas, regulamento, `live_ranking`, `min_visits`, `weights`, `tiebreakers`, `results_at`), `bt_edition_categories`, `bt_entries` (código CB-, um por estabelecimento e edição, colocação e nota congeladas no resultado), `bt_jurors` (convite por e-mail), `bt_visits` (única por inscrição e jurado).
- `bt_evaluations` (imutável): `scores` em décimos por item, `score` em centésimos, `comment` criptografado, `photos` com sha256 em disco privado, `distance_m`, `prev_hash` e `hash` (HMAC encadeado por edição), anulação com autor e motivo.
- Prêmios: `bt_sponsors` (cotas master/ouro/prata/apoio), `bt_prizes` (por colocação geral ou da categoria, ou manual), `bt_awards` (código PR-, entrega).

### Migração 000070 (Barbeiros da Quebrada, ADR-088)
- Barbearia e equipe: `bb_shops` (slug único, `status` draft/published/suspended, endereço, lat/lng, `hours` jsonb, `booking` jsonb com regras de agendamento, `queue_enabled`/`queue_open`, nota média), `bb_shop_photos`, `bb_members` (`role` owner/manager/barber/reception, `perms`, `schedule` jsonb, comissão em pontos-base de serviço e de produto, convite por e-mail), `bb_services` (duração, preço, "a partir de", comissão própria opcional), `bb_blocks` (bloqueios de agenda).
- Agenda e pagamento: `bb_appointments` (código BB-, cliente com conta ou de balcão com nome/telefone criptografados, `starts_at`/`ends_at` em UTC, status, sinal, cupom), `bb_appointment_items`, `bb_payment_accounts` (OAuth Mercado Pago da barbearia, tokens criptografados), `bb_payments` (modelo `DepositPayment`: preferência, id do pagamento, status, estorno).
- Fila: `bb_queue_entries` (número do dia, token de 24 caracteres para acompanhar sem login, status waiting/called/in_service/done/left).
- Caixa: `bb_shop_products` (balcão, estoque opcional), `bb_sales` (código VD-, forma de pagamento, desconto, cancelamento com motivo), `bb_sale_items` (barbeiro e comissão por item), `bb_cash_closings` (um por dia, esperado × contado).
- Social: `bb_reviews` (uma por atendimento, resposta da barbearia), `bb_posts` (foto WebP, legenda, tags, verificado), `bb_post_likes`, `bb_post_comments`, `bb_reports`, `bb_follows` (`offers` = aceite de ofertas).
- Clientes e campanhas: `bb_campaigns` (público, status, destinatários), `bb_coupons`, `bb_coupon_uses`, `bb_notices` (único por usuário + campanha).
- Loja: `bb_store_categories`, `bb_store_products` (cópia da Nuvemshop, `featured`), `bb_integrations` (loja conectada, token criptografado, última sincronização e erro).

### Migração 000069 (Marceneiros — suporte da plataforma, ADR-085)
- `mc_support_tickets`: `workshop_id`, `user_id`, `code` (SP-), `category`, `subject`, `status` (open, answered, waiting, closed), `priority` (low, normal, high), `last_message_at`.
- `mc_support_messages` (imutável): `ticket_id`, `user_id`, `from_platform`, `body`, `created_at`.

### Migração 000068 (Marceneiros — comentários internos, ADR-084)
- `mc_comments`: `workshop_id`, `target_type` (project, order, production_order), `target_id`, `user_id`, `body`, `created_at`. Índice por marcenaria + alvo.

### Migração 000067 (Marceneiros — assistente e avisos, ADR-082)
- `mc_assistant_logs`: `workshop_id`, `user_id`, `question` (sem dados pessoais), `mode` (rules, ai), `tool`, `args`, `status` (ok, no_tool, forbidden, error), `error`, `created_at`.
- `mc_notifications`: `user_id`, `workshop_id`, `event`, `title`, `body`, `link`, `read_at`, `created_at`.
- `mc_automation_logs`: `workshop_id`, `key`, `ref_type`, `ref_id`, `period`, `recipients` — único (`workshop_id`, `key`, `ref_type`, `ref_id`, `period`).
- `mc_charge_rules`: + `erp_assistant_ai` (desligada).

### Migração 000066 (Marceneiros — pessoas, ADR-081)
- `mc_employees`: `user_id` (acesso, opcional), `code` (CL-), `name`, `kind` (staff, outsourced), `job_role`, `document` (criptografado) + `document_masked`, `phone` (criptografado), `email`, `hired_on`, `terminated_on`, `status`, `hourly_cost_cents` (opcional), `payroll_ref`, `notes`.
- `mc_time_entries`: `employee_id`, `project_id`, `production_order_id`, `stage`, `work_date`, `started_at`/`ended_at` (hora), `minutes`, `note`, `status` (pending, approved, rejected), `decided_by`, `decided_at`, `decision_note`, `created_by`.
- `mc_employee_bonuses`: `employee_id`, `kind` (bonus, commission), `description`, `amount_cents`, `month` (AAAA-MM), `status` (pending, approved, posted, cancelled), `transaction_id`.
- `mc_expense_claims`: `employee_id`, `project_id`, `category`, `description`, `amount_cents`, `spent_on`, `receipt_disk`/`receipt_path` (privado), `status` (submitted, approved, rejected, posted), decisão, `transaction_id`.
- `mc_employee_documents`: `employee_id`, `kind` (contract, id, aso, certificate, other), `name`, `disk`/`path` (privado), `mime`, `bytes`, `expires_on`.
- `mc_trainings`: `employee_id`, `title`, `provider`, `completed_on`, `expires_on`, `hours`, `notes`.

### Migração 000065 (Marceneiros — entregas, montagens e assistência, ADR-080)
- `mc_vehicles`: `name` (único por marcenaria), `plate`, `capacity_kg`, `capacity_m3`, `status` (active, maintenance, inactive), `notes`.
- `mc_crews`: `name`, `kind` (delivery, assembly, both), `leader_user_id`, `member_ids` (json de usuários da marcenaria), `external_members` (texto), `active`.
- `mc_deliveries`: `code` (EN-), `order_id`, `ticket_id`, `kind` (delivery, installation, both, assistance), `status` (scheduled, loading, in_transit, on_site, completed, failed, cancelled), `scheduled_start/end`, `route_date`, `route_position`, `vehicle_id`, `crew_id`, `driver_user_id`, `address` e `contact_phone` (criptografados), `lat`/`lng`, `contact_name`, `loading_checklist`/`tools_checklist` (json), `instructions`, `departed_at`, `arrived_at`, `completed_at`, `received_by_name`, `received_by_document` (mascarado), `completion_term`, `completion_hash`, `customer_rating`, `customer_comment`, `failure_reason`, `labor_minutes`, `created_by`.
- `mc_delivery_volumes`: `delivery_id`, `code` (VOL-), `description`, `piece_uids` (json PC-), `loaded_at`, `delivered_at`, `damaged`.
- `mc_delivery_occurrences`: `delivery_id`, `kind`, `description`, `parts_needed` (json), `status` (open, resolved), `resolution`, `ticket_id`, `user_id`.
- `mc_service_tickets`: `code` (AT-), `order_id`, `project_id`, `warranty_id`, `customer_user_id`, `customer_id`, `channel`, `category`, `priority`, `description`, `status` (open, scheduled, in_service, waiting_parts, resolved, closed, rejected), `under_warranty` (decisão), `warranty_note` (sugestão), `assigned_user_id`, `parts` (json com preço unitário ou vazio), custos em centavos (`parts`, `labor`, `travel`, `extra`, `total`), `labor_minutes`, `cost_complete`, `charged_to`, `receivable_id`, `production_order_id` (RP-), `resolution`, `customer_rating`, `customer_comment`, `resolved_at`, `closed_at`.
- `mc_ticket_events` (imutável): `ticket_id`, `kind`, `body`, `user_id`, `by_customer`, `created_at`.
- `mc_logistics_photos`: `delivery_id`/`occurrence_id`/`ticket_id`, `kind` (delivery, signature, damage, site, installed, ticket), `path` (disco privado), `bytes`, `user_id`, `by_customer`.

### Migração 000064 (Marceneiros — propostas, contratos e fiscal preparado, ADR-079)
- `mc_quotes`: + `customer_id`, `delivery_days`, `warranty_text`, `payment_terms`, `conditions`, `payment_methods` (json), `payment_schedule` (json: label, bp, trigger, due_days, due_on), `content_hash`, `decided_at`; status passa a aceitar `changes_requested`.
- `mc_quote_links`: `quote_id`, `token_hash` (SHA-256, único), `expires_at`, `revoked_at`, `views`, `last_viewed_at`, `created_by`.
- `mc_quote_decisions` (imutável): `quote_id`, `version`, `decision` (approved, changes_requested, rejected), `signer_name`, `signer_document_masked`, `signer_document_hash` (HMAC), `signer_email` (criptografado), `message`, `content_hash`, `via` (link, account, inperson), `user_id`, `ip`, `user_agent`, `created_at`.
- `mc_order_payment_stages`: `order_id`, `position`, `label`, `trigger` (approval, production, delivery, completion, date), `due_on`, `due_days`, `amount_cents`, `status` (pending, billed, cancelled), `transaction_id`, `billed_at`.
- `mc_contract_templates`: `kind`, `name`, `body`, `version`, `legal_review` (pending, reviewed), `reviewed_by`, `reviewed_at`, `active`. `mc_contracts`: `code` (CT-), `template_id`, `template_version`, `quote_id`, `order_id`, `customer_id`, `kind`, `title`, `body` (congelado), `content_hash`, `status` (draft, sent, signed, cancelled), `token_hash`, `link_expires_at`, dados do aceite (nome, documento mascarado, IP, navegador), `signature_provider`, `provider_envelope_id`, datas e motivo de cancelamento.
- `mc_fiscal_settings` (uma por marcenaria): `regime`, `environment`, IE/IM, `nfse_standard`, séries e próximos números NF-e/NFC-e, `nfce_csc_id`/`nfce_csc` (criptografados), `certificate_path` (arquivo criptografado em disco privado), `certificate_password` (criptografada), `certificate_subject`, `certificate_document`, `certificate_valid_until`, `accountant_name`, `accountant_contact` (criptografado), `enabled`.
- `mc_fiscal_rules`: `name`, `operation`, `document_model` (55, 65, nfse), `cfop`, `icms_cst`, `icms_csosn`, `taxes` (json em pontos-base, do contador), `service_code`, `version`, `valid_from`, `valid_until`, `approved_by`, `active`.
- `mc_fiscal_documents`: `model`, `status` (draft, invalid, ready), `environment`, `rule_id`, `rule_version`, `pos_sale_id`, `order_id`, `total_cents`, `payload`, `issues`, `number`, `series`, `access_key`, `xml_path` (para quando a emissão existir).


## WhatsApp CRM (ADR-086) — tabelas `wa_*`

Criadas pelo próprio serviço Python (`whatsapp-crm/wacrm/models.py`, `create_all` na subida), no mesmo PostgreSQL. Telefone e textos criptografados com Fernet (`WACRM_DATA_KEY`); busca exata por HMAC.

- `wa_agents`: `user_id` (conta do ecossistema, preenchido no 1º acesso), `name`, `email` (único), `active`, `online`, `max_open`, `last_seen_at`. No máximo 4 ativos.
- `wa_contacts`: `jid_hash` (único) + `jid_enc`, `phone_hash` + `phone_enc`, `push_name`, `display_name`, `tags` (json), `stage` (legado; o funil agora é dos negócios), `topic`, `email_enc`, `company`, `city`, `source`, `owner_id`, `news_at` (quando aceitou novidades), `news_origin`, `opted_out`, `blocked`, `last_message_at`.
- `wa_conversations`: `contact_id`, `status` (bot, queue, assigned, closed), `agent_id`, `topic`, `bot_state` (json), `unread`, `close_reason`, `opened_at`, `queued_at`, `first_response_at`, `closed_at`, `last_message_at`, `survey_sent_at`, `survey_score` (1 a 5), `survey_at`.
- `wa_messages`: `conversation_id`, `direction` (in, out), `author` (contact, bot, agent, system, phone), `agent_id`, `body_enc`, `kind`, `wa_id` (único, evita duplicar), `status` (received, pending, sent, delivered, read, failed), `error`, `intent`, `media_state` (pending, ready, failed, too_big, once), `media_key` (arquivo criptografado no disco), `media_mime`, `media_name_enc`, `media_size`.
- `wa_notes`: `contact_id`, `agent_id`, `author_name`, `body_enc`.
- `wa_deals` (ADR-096): `contact_id`, `title`, `value_cents` (vazio = não informado), `status` (open, won, lost), `stage`, `topic`, `agent_id`, `expected_close`, `lost_reason`, `stage_at`, `closed_at`.
- `wa_tasks` (ADR-096): `contact_id`, `deal_id`, `agent_id`, `kind`, `title_enc`, `due_at`, `done_at`, `notified_at`.
- `wa_activities` (ADR-096): `contact_id`, `deal_id`, `kind`, `body_enc`, `author_name`. Linha do tempo do cliente.
- `wa_faq`: `question`, `answer`, `keywords`, `topic`, `active`, `position`.
- `wa_quick_replies`: `shortcut` (único), `body`.
- `wa_settings`: `key` (bot, distribution, sales, legacy_funnel), `value` (json).
- `wa_audit_logs`: `user_id`, `action`, `target`, `context` (json).
