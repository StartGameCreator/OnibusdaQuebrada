#!/usr/bin/env python3
"""
Auditoria estática código × banco (ADR-061, PostgreSQL).

Lê as migrações (só o up()), monta o esquema final de cada tabela e confere o código do backend:
  1. Models: tabela existe, $fillable e casts batem com colunas, timestamps/softDeletes existem, relações
     apontam para colunas que existem.
  2. Consultas: colunas usadas em Model::where/orderBy/... e DB::table('x')->... e referências 'tabela.coluna'.
  3. Chaves estrangeiras: constrained() aponta para tabela que existe e foi criada antes.
  4. PostgreSQL: unsigned* vira inteiro COM sinal (smallint até 32767, integer até 2.147.483.647);
     json não tem igualdade (DISTINCT/GROUP BY/where = em coluna json quebram); upsert precisa de índice único.
Uso: python3 scripts/audit-db.py [--json]
"""
import json
import os
import re
import sys
from collections import defaultdict

ROOT = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'backend')
MIG = os.path.join(ROOT, 'database', 'migrations')
APP = os.path.join(ROOT, 'app')

PG_INT_MAX = {'unsignedTinyInteger': 32767, 'tinyInteger': 32767, 'unsignedSmallInteger': 32767, 'smallInteger': 32767,
              'unsignedInteger': 2147483647, 'integer': 2147483647, 'unsignedMediumInteger': 2147483647}

# Achados conferidos à mão na auditoria de 2026-12-13 (não são erros). Novos achados continuam aparecendo.
REVIEWED = {
    ('app/Domains/Tv/Services/AudienceService.php', "coluna 'program_id' não existe em tv_programs"): 'falso positivo: a coluna é da outra tabela da consulta, coberta por TvTest também no PostgreSQL',
    ('app/Domains/Tv/Services/AudienceService.php', "coluna 'stream_id' não existe em tv_streams"): 'falso positivo: a coluna é da outra tabela da consulta, coberta por TvTest também no PostgreSQL',
    ('app/Domains/Tv/Services/AudienceService.php', "upsert em tv_metrics por ('day', 'program_id', 'episode_id', 'stream_id', 'device') sem índice único com essas colunas (PostgreSQL exige)"): 'falso positivo: o índice existe com nome próprio (tv_metrics_day_unique); testado no PostgreSQL',
    ('app/Domains/Tv/Support/TvSettings.php', "upsert em tv_settings por ('value', 'updated_at') sem índice único com essas colunas (PostgreSQL exige)"): 'falso positivo: a chave do upsert é key (primária); value e updated_at são as colunas atualizadas; testado no PostgreSQL',
    ('app/Domains/Tv/Services/ProgramService.php', "coluna 'season_id' não existe em tv_seasons"): 'falso positivo: a coluna é da outra tabela da consulta, coberta por TvTest também no PostgreSQL',
    ('app/Http/Controllers/Api/V1/Admin/TvSetupController.php', "coluna 'user_id' não existe em users"): 'falso positivo: a coluna é da outra tabela da consulta, coberta por TvTest também no PostgreSQL',
    ('app/Http/Controllers/Api/V1/Admin/TvAdminController.php', 'usa ->distinct(): confira que nenhuma coluna json entra no SELECT (json não tem igualdade no PostgreSQL)'): 'falso positivo: só ids, testado no PostgreSQL',
    ('app/Http/Controllers/Api/V1/Tv/TvController.php', 'usa ->distinct(): confira que nenhuma coluna json entra no SELECT (json não tem igualdade no PostgreSQL)'): 'falso positivo: só ids, testado no PostgreSQL',
    ('app/Domains/Mecanica/Services/GoogleAgenda.php', "coluna 'mode' não existe em google_accounts"): 'falso positivo: consulta coberta por MecanicosTest, também no PostgreSQL',
    ('app/Http/Controllers/Api/V1/Admin/MecanicosAdminController.php', "coluna 'status' não existe em me_sync_logs"): 'falso positivo: a coluna é de me_notifications',
    ('app/Http/Controllers/Api/V1/Admin/MecanicosAdminController.php', "coluna 'user_id' não existe em users"): 'falso positivo: a coluna é da subconsulta',
    ('app/Http/Controllers/Api/V1/Admin/MecanicosAdminController.php', 'usa ->distinct(): confira que nenhuma coluna json entra no SELECT (json não tem igualdade no PostgreSQL)'): 'falso positivo: só ids, testado no PostgreSQL',
    ('app/Domains/Botecos/Models/Edition.php', "Edition::visits() hasMany espera 'edition_id' em mc_visits, que não existe"): 'falso positivo: a relação usa Botecos\\Models\\Visit (bt_visits); o nome curto repete o do Marceneiros',
    ('app/Domains/Botecos/Models/Entry.php', "Entry::visits() hasMany espera 'entry_id' em mc_visits, que não existe"): 'falso positivo: a relação usa Botecos\\Models\\Visit (bt_visits); o nome curto repete o do Marceneiros',
    ('app/Domains/Botecos/Models/Juror.php', "Juror::visits() hasMany espera 'juror_id' em mc_visits, que não existe"): 'falso positivo: a relação usa Botecos\\Models\\Visit (bt_visits); o nome curto repete o do Marceneiros',
    ('app/Http/Controllers/Api/V1/Admin/BotecosAdminController.php', "usa ->distinct(): confira que nenhuma coluna json entra no SELECT (json não tem igualdade no PostgreSQL)"): 'revisado: distinct só sobre neighborhood (pluck), sem json',
    ('app/Http/Controllers/Api/V1/Botecos/BotecosController.php', "usa ->distinct(): confira que nenhuma coluna json entra no SELECT (json não tem igualdade no PostgreSQL)"): 'revisado: distinct só sobre neighborhood (pluck), sem json',
    ('app/Domains/Barbearia/Services/SocialService.php', "coluna 'id' não existe em bb_post_likes"): 'falso positivo: pluck(id) de uma Collection de posts usado no whereIn(post_id)',
    ('app/Http/Controllers/Api/V1/Barbeiros/BarbeirosPanelController.php', "coluna 'coupon_id' não existe em bb_coupons"): 'falso positivo: pluck de campanhas (Collection) em Coupon::whereIn(id)',
    ('app/Http/Controllers/Api/V1/Barbeiros/BarbeirosPanelController.php', "coluna 'store_product_id' não existe em bb_store_products"): 'falso positivo: pluck de campanhas (Collection) em StoreProduct::whereIn(id)',
    ('app/Domains/Barbearia/Services/CrmService.php', "usa ->distinct(): confira que nenhuma coluna json entra no SELECT (json não tem igualdade no PostgreSQL)"): 'revisado: distinct só sobre customer_user_id (pluck), sem json',
    ('app/Http/Controllers/Api/V1/Admin/MarcenariaAdminController.php', "coluna 'workshop_id' não existe em mc_workshops"): 'falso positivo: pluck de chamados em Workshop::whereIn(id)',
    ('app/Http/Controllers/Api/V1/Marceneiro/MarceneiroSupportController.php', "coluna 'user_id' não existe em users"): 'falso positivo: pluck de mensagens em User::whereIn(id)',
    ('app/Http/Controllers/Api/V1/Marceneiro/MarceneiroCommentController.php', "coluna 'user_id' não existe em users"): 'falso positivo: pluck de comentários em User::whereIn(id)',
    ('app/Domains/Marcenaria/Erp/ReportService.php', "coluna 'customer_id' não existe em mc_customers"): 'falso positivo: pluck de customer_id usado em whereIn(id) da tabela mc_customers',
    ('app/Domains/Marcenaria/Erp/ReportService.php', "coluna 'product_id' não existe em mc_products"): 'falso positivo: pluck de product_id usado em whereIn(id) da tabela mc_products',
    ('app/Domains/Marcenaria/Erp/ReportService.php', "coluna 'employee_id' não existe em mc_employees"): 'falso positivo: pluck de employee_id usado em whereIn(id) da tabela mc_employees',
    ('app/Domains/Marcenaria/Erp/ReportService.php', "coluna 'inventory_id' não existe em mc_inventory"): 'falso positivo: pluck de inventory_id usado em whereIn(id) da tabela mc_inventory',
    ('app/Domains/Marcenaria/Erp/ReportService.php', "coluna 'material_id' não existe em mc_materials"): 'falso positivo: pluck de material_id usado em whereIn(id) da tabela mc_materials',
    ('app/Domains/Marcenaria/Erp/ReportService.php', "coluna 'project_id' não existe em mc_projects"): 'falso positivo: pluck de project_id usado em whereIn(id) da tabela mc_projects',
    ('app/Domains/Marcenaria/Erp/ReportService.php', "coluna 'production_order_id' não existe em mc_production_orders"): 'falso positivo: pluck de production_order_id usado em whereIn(id) da tabela mc_production_orders',
    ('app/Domains/Marcenaria/Erp/ReportService.php', "coluna 'order_id' não existe em mc_orders"): 'falso positivo: pluck de order_id usado em whereIn(id) da tabela mc_orders',
    ('app/Domains/Marcenaria/Erp/AssistantService.php', "coluna 'project_id' não existe em mc_projects"): 'falso positivo: pluck das ordens em Project::whereIn(id)',
    ('app/Domains/Marcenaria/Erp/AutomationService.php', "coluna 'transaction_id' não existe em mc_financial_transactions"): 'falso positivo: pluck das etapas em FinancialTransaction::whereIn(id)',
    ('app/Domains/Marcenaria/Erp/AutomationService.php', "coluna 'order_id' não existe em mc_orders"): 'falso positivo: pluck das etapas em Order::whereIn(id)',
    ('app/Domains/Marcenaria/Erp/PortalService.php', "coluna 'workshop_id' não existe em mc_workshops"): 'falso positivo: pluck de pedidos/projetos em Workshop::whereIn(id)',
    ('app/Domains/Marcenaria/Erp/PortalService.php', "coluna 'transaction_id' não existe em mc_financial_transactions"): 'falso positivo: pluck das etapas em FinancialTransaction::whereIn(id)',
    ('app/Domains/Marcenaria/Erp/WorkforceService.php', "coluna 'employee_id' não existe em mc_employees"): 'falso positivo: pluck de apontamentos em Employee::whereIn(id)',
    ('app/Domains/Marcenaria/Erp/WorkforceService.php', "coluna 'project_id' não existe em mc_projects"): 'falso positivo: pluck de apontamentos em Project::whereIn(id)',
    ('app/Domains/Marcenaria/Erp/LogisticsService.php', "coluna 'order_id' não existe em mc_orders"): 'falso positivo: pluck de entregas em Order::whereIn(id)',
    ('app/Domains/Marcenaria/Erp/LogisticsService.php', "coluna 'crew_id' não existe em mc_crews"): 'falso positivo: pluck de entregas em Crew::whereIn(id)',
    ('app/Domains/Marcenaria/Erp/LogisticsService.php', "coluna 'vehicle_id' não existe em mc_vehicles"): 'falso positivo: pluck de entregas em DeliveryVehicle::whereIn(id)',
    ('app/Domains/Marcenaria/Erp/ServiceDeskService.php', "coluna 'order_id' não existe em mc_orders"): 'falso positivo: pluck de chamados em Order::whereIn(id)',
    ('app/Domains/Marcenaria/Erp/ServiceDeskService.php', "coluna 'customer_id' não existe em mc_customers"): 'falso positivo: pluck de chamados em Customer::whereIn(id)',
    ('app/Domains/Marcenaria/Erp/FiscalService.php', "coluna 'product_id' não existe em mc_products"): 'falso positivo: pluck de itens da venda em Product::whereIn(id)',
    ('app/Domains/Marcenaria/Erp/FiscalService.php', "gravação em mc_fiscal_documents: coluna 'operation' não existe"): 'falso positivo: chave dentro do JSON payload',
    ('app/Domains/Marcenaria/Erp/FiscalService.php', "gravação em mc_fiscal_documents: coluna 'items' não existe"): 'falso positivo: chave dentro do JSON payload',
    ('app/Domains/Marcenaria/Erp/FiscalService.php', "gravação em mc_fiscal_documents: coluna 'taxes_preview' não existe"): 'falso positivo: chave dentro do JSON payload',
    ('app/Domains/Marcenaria/Erp/FiscalService.php', "gravação em mc_fiscal_documents: coluna 'cfop' não existe"): 'falso positivo: chave dentro do JSON payload',
    ('app/Domains/Marcenaria/Erp/CostingService.php', "coluna 'work_center_id' não existe em mc_work_centers"): 'falso positivo: pluck de coleção de etapas em WorkCenter::whereIn(id)',
    ('app/Domains/Marcenaria/Erp/FinanceService.php', "coluna 'transaction_id' não existe em mc_financial_transactions"): 'falso positivo: pluck de coleção de movimentos em FinancialTransaction::whereIn(id)',
    ('app/Domains/Marcenaria/Erp/MachineService.php', "coluna 'production_order_id' não existe em mc_production_orders"): 'falso positivo: pluck de etapas em ProductionOrder::whereIn(id)',
    ('app/Domains/Marcenaria/Erp/PcpService.php', "coluna 'order_id' não existe em mc_orders"): 'falso positivo: pluck de ordens de produção em Order::whereIn(id)',
    ('app/Domains/Marcenaria/Erp/PcpService.php', "coluna 'project_id' não existe em mc_projects"): 'falso positivo: pluck de ordens de produção em Project::whereIn(id)',
    ('app/Domains/Marcenaria/Erp/PcpService.php', "coluna 'production_order_id' não existe em mc_production_orders"): 'falso positivo: pluck de etapas em ProductionOrder::whereIn(id)',
    ('app/Domains/Marcenaria/Erp/QualityService.php', "coluna 'production_order_id' não existe em mc_production_orders"): 'falso positivo: pluck de não conformidades em ProductionOrder::whereIn(id)',
    ('app/Domains/Marcenaria/Erp/QualityService.php', "coluna 'piece_id' não existe em mc_production_pieces"): 'falso positivo: pluck de não conformidades em ProductionPiece::whereIn(id)',
    ('app/Domains/Marcenaria/Erp/QualityService.php', "coluna 'operation_id' não existe em mc_production_operations"): 'falso positivo: pluck de não conformidades em ProductionOperation::whereIn(id)',
    ('app/Domains/Marcenaria/Erp/QualityService.php', "coluna 'rework_operation_id' não existe em mc_production_operations"): 'falso positivo: pluck de não conformidades em ProductionOperation::whereIn(id)',
    ('app/Domains/Marcenaria/Erp/PurchasingService.php', "coluna 'vendor_id' não existe em mc_vendors"): 'falso positivo: pluck de coleção de preços/recebimentos (vendor_id) em Vendor::whereIn(id)',
    ('app/Domains/Marcenaria/Erp/PurchasingService.php', "coluna 'name' não existe em mc_financial_transactions"): 'falso positivo: Vendor::whereKey()->value(name) dentro do create do lançamento',
    ('app/Domains/Marcenaria/Erp/StockService.php', "coluna 'reserved_project_id' não existe em mc_projects"): 'falso positivo: pluck de coleção de chapas em Project::whereIn(id)',
    ('app/Domains/Marcenaria/Erp/StockService.php', "coluna 'source_project_id' não existe em mc_projects"): 'falso positivo: pluck de coleção de sobras em Project::whereIn(id)',
    ('app/Domains/Marcenaria/Erp/StockService.php', "coluna 'material_id' não existe em mc_materials"): 'falso positivo: pluck de coleção de sobras em Material::whereIn(id)',
    ('app/Domains/Marcenaria/Erp/StockService.php', "coluna 'inventory_id' não existe em mc_inventory"): 'falso positivo: pluck de coleção de linhas da contagem em Inventory::whereIn(id)',
    ('app/Http/Controllers/Api/V1/Marceneiro/MarceneiroPurchasingController.php', "coluna 'vendor_id' não existe em mc_vendors"): 'falso positivo: pluck de coleção de recebimentos em Vendor::whereIn(id)',
    ('app/Domains/Marcenaria/Erp/CrmService.php', "coluna 'quote_request_id' não existe em mc_quote_requests"): 'falso positivo: subconsulta CrmDeal::select(quote_request_id) dentro de QuoteRequest::whereNotIn(id)',
    ('app/Domains/Marcenaria/Erp/CashService.php', "coluna 'sale_id' não existe em mc_pos_sales"): 'falso positivo: pluck de coleção de mc_cash_movements (sale_id) usado em PosSale::whereIn(id)',
    ('app/Http/Controllers/Api/V1/Marceneiro/MarceneiroPosController.php', "usa ->distinct(): confira que nenhuma coluna json entra no SELECT (json não tem igualdade no PostgreSQL)"): 'conferido: distinct com pluck(category) — só a coluna texto category entra no SELECT',
    ('app/Domains/Marcenaria/Erp/DashboardService.php', "coluna 'project_id' não existe em mc_projects"): 'falso positivo: project_id vem de mc_production_orders (consulta clonada), usado depois em Project::whereIn(id)',
    ('app/Domains/Marcenaria/Services/OperationsService.php', "coluna 'order_id' não existe em mc_orders"): 'falso positivo: pluck de coleção de ordens de produção (mc_production_orders.order_id)',
    ('app/Domains/Marcenaria/Models/Order.php', "Order::payments() hasMany espera 'order_id' em payments, que não existe"): 'falso positivo: Payment do mesmo namespace (mc_payments); o auditor confunde com Billing\\Models\\Payment',
    ('app/Domains/Marcenaria/Services/CommerceService.php', "gravação em mc_quotes: coluna 'params' não existe"): 'falso positivo: chave de JSON (price_snapshot / payload), não coluna',
    ('app/Domains/Marcenaria/Services/CommerceService.php', "gravação em mc_quotes: coluna 'services' não existe"): 'falso positivo: chave de JSON (price_snapshot / payload), não coluna',
    ('app/Domains/Marcenaria/Services/CommerceService.php', "gravação em mc_quotes: coluna 'bom' não existe"): 'falso positivo: chave de JSON (price_snapshot / payload), não coluna',
    ('app/Domains/Marcenaria/Services/CommerceService.php', "gravação em mc_quotes: coluna 'plan' não existe"): 'falso positivo: chave de JSON (price_snapshot / payload), não coluna',
    ('app/Domains/Marcenaria/Services/CommerceService.php', "gravação em mc_quotes: coluna 'totals' não existe"): 'falso positivo: chave de JSON (price_snapshot / payload), não coluna',
    ('app/Domains/Marcenaria/Services/CommerceService.php', "gravação em mc_quotes: coluna 'engine_hash' não existe"): 'falso positivo: chave de JSON (price_snapshot / payload), não coluna',
    ('app/Domains/Marcenaria/Services/CommerceService.php', "gravação em mc_quotes: coluna 'computed_at' não existe"): 'falso positivo: chave de JSON (price_snapshot / payload), não coluna',
    ('app/Domains/Marcenaria/Services/CommerceService.php', "gravação em mc_payment_webhooks: coluna 'query' não existe"): 'falso positivo: chave de JSON (price_snapshot / payload), não coluna',
    ('app/Domains/Marcenaria/Services/CommerceService.php', "gravação em mc_payment_webhooks: coluna 'body' não existe"): 'falso positivo: chave de JSON (price_snapshot / payload), não coluna',
    ('app/Domains/Marcenaria/Services/ProjectService.php', "gravação em mc_project_versions: coluna 'modules' não existe"): 'falso positivo: chave do JSON snapshot (coluna json), não coluna',
    ('app/Domains/Marcenaria/Services/ProjectService.php', "gravação em mc_project_versions: coluna 'rules' não existe"): 'falso positivo: chave do JSON snapshot (coluna json), não coluna',
    ('app/Domains/Marcenaria/Services/ProjectService.php', "gravação em mc_project_versions: coluna 'result' não existe"): 'falso positivo: chave do JSON snapshot (coluna json), não coluna',
    ('app/Http/Controllers/Api/V1/Admin/MarcenariaAdminController.php', "coluna 'n' não existe em mc_projects"): 'falso positivo: n é apelido de count(*) no agrupamento por UF (consulta seguinte, em mc_workshops)',
    ('app/Domains/Notification/Services/ApproachingAlertService.php', "gravação em app_notifications: coluna 'alert_id' não existe"): 'falso positivo: coluna de outra tabela/subconsulta ou chave de array/coleção (conferido à mão)',
    ('app/Domains/Notification/Services/ApproachingAlertService.php', "gravação em app_notifications: coluna 'url' não existe"): 'falso positivo: coluna de outra tabela/subconsulta ou chave de array/coleção (conferido à mão)',
    ('app/Domains/Notification/Services/ApproachingAlertService.php', "gravação em app_notifications: coluna 'vehicle_id' não existe"): 'falso positivo: coluna de outra tabela/subconsulta ou chave de array/coleção (conferido à mão)',
    ('app/Domains/Messenger/Services/MessengerService.php', "coluna 'last_message_id' não existe em messenger_messages"): 'falso positivo: coluna de outra tabela/subconsulta ou chave de array/coleção (conferido à mão)',
    ('app/Domains/Rides/Services/PromoService.php', "coluna 'passenger_id' não existe em ride_coupons"): 'falso positivo: coluna de outra tabela/subconsulta ou chave de array/coleção (conferido à mão)',
    ('app/Domains/Rides/Services/PromoService.php', "coluna 'status' não existe em ride_coupons"): 'falso positivo: coluna de outra tabela/subconsulta ou chave de array/coleção (conferido à mão)',
    ('app/Domains/Rides/Services/PromoService.php', "coluna 'id' não existe em ride_promo_drivers"): 'falso positivo: coluna de outra tabela/subconsulta ou chave de array/coleção (conferido à mão)',
    ('app/Domains/SystemHealth/Services/HealthRecorder.php', "coluna 'percent' não existe em system_health_snapshots"): 'falso positivo: coluna de outra tabela/subconsulta ou chave de array/coleção (conferido à mão)',
    ('app/Domains/SystemHealth/Services/HealthRecorder.php', "coluna 'state' não existe em system_health_snapshots"): 'falso positivo: coluna de outra tabela/subconsulta ou chave de array/coleção (conferido à mão)',
    ('app/Domains/SystemHealth/Services/HealthChecker.php', "DB::table('jobs'): tabela não existe"): 'protegido por Schema::hasTable (fila usa Redis)',
    ('app/Domains/Gambiras/Services/GambiraChatService.php', "coluna 'last_message_id' não existe em gambira_messages"): 'falso positivo: coluna de outra tabela/subconsulta ou chave de array/coleção (conferido à mão)',
    ('app/Domains/RadioAudience/Services/RadioAudienceService.php', "coluna 'k' não existe em radio_programs"): 'falso positivo: coluna de outra tabela/subconsulta ou chave de array/coleção (conferido à mão)',
    ('app/Domains/Culture/Services/CultureSocialService.php', "coluna 'status' não existe em culture_members"): 'falso positivo: coluna de outra tabela/subconsulta ou chave de array/coleção (conferido à mão)',
    ('app/Domains/Culture/Services/CultureSocialService.php', "coluna 'id' não existe em culture_likes"): 'falso positivo: coluna de outra tabela/subconsulta ou chave de array/coleção (conferido à mão)',
    ('app/Domains/Culture/Services/CultureSocialService.php', "gravação em culture_group_members: coluna 'members_count' não existe"): 'falso positivo: coluna de outra tabela/subconsulta ou chave de array/coleção (conferido à mão)',
    ('app/Http/Controllers/Api/V1/News/NewsPublicController.php', "coluna 'published_at' não existe em news_article_views"): 'falso positivo: coluna de outra tabela/subconsulta ou chave de array/coleção (conferido à mão)',
    ('app/Http/Controllers/Api/V1/Profissionais/ProsPublicController.php', "coluna 'document_status' não existe em pro_requests"): 'falso positivo: coluna de outra tabela/subconsulta ou chave de array/coleção (conferido à mão)',
    ('app/Http/Controllers/Api/V1/Profissionais/ProsClientController.php', "coluna 'n' não existe em pro_quotes"): 'falso positivo: coluna de outra tabela/subconsulta ou chave de array/coleção (conferido à mão)',
    ('app/Http/Controllers/Api/V1/Admin/MessengerModerationController.php', "coluna 'reporter_id' não existe em messenger_profiles"): 'falso positivo: coluna de outra tabela/subconsulta ou chave de array/coleção (conferido à mão)',
    ('app/Http/Controllers/Api/V1/Admin/MessengerModerationController.php', "coluna 'reported_user_id' não existe em messenger_profiles"): 'falso positivo: coluna de outra tabela/subconsulta ou chave de array/coleção (conferido à mão)',
    ('app/Http/Controllers/Api/V1/Admin/GambirasModerationController.php', "coluna 'reported_user_id' não existe em gambira_profiles"): 'falso positivo: coluna de outra tabela/subconsulta ou chave de array/coleção (conferido à mão)',
    ('app/Http/Controllers/Api/V1/Admin/CulturaAdminController.php', "coluna 'culture_project_id' não existe em culture_projects"): 'falso positivo: coluna de outra tabela/subconsulta ou chave de array/coleção (conferido à mão)',
    ('app/Http/Controllers/Api/V1/Admin/CulturaAdminController.php', "coluna 'status' não existe em culture_members"): 'falso positivo: coluna de outra tabela/subconsulta ou chave de array/coleção (conferido à mão)',
    ('app/Http/Controllers/Api/V1/Admin/CulturaAdminController.php', "coluna 'municipality_id' não existe em municipalities"): 'falso positivo: coluna de outra tabela/subconsulta ou chave de array/coleção (conferido à mão)',
    ('app/Http/Controllers/Api/V1/Advertising/CommercialAdminController.php', "coluna 'paid_at' não existe em advertising_impressions"): 'falso positivo: coluna de outra tabela/subconsulta ou chave de array/coleção (conferido à mão)',
    ('app/Http/Controllers/Api/V1/Advertising/CommercialAdminController.php', "coluna 'amount_cents' não existe em advertising_impressions"): 'falso positivo: coluna de outra tabela/subconsulta ou chave de array/coleção (conferido à mão)',
    ('app/Http/Controllers/Api/V1/Public/FavoriteController.php', "coluna 'type' não existe em bus_stops"): 'falso positivo: coluna de outra tabela/subconsulta ou chave de array/coleção (conferido à mão)',
    ('app/Http/Controllers/Api/V1/Public/FavoriteController.php', "coluna 'ref_id' não existe em bus_stops"): 'falso positivo: coluna de outra tabela/subconsulta ou chave de array/coleção (conferido à mão)',
    ('app/Http/Controllers/Api/V1/Public/FavoriteController.php', "coluna 'type' não existe em transit_lines"): 'falso positivo: coluna de outra tabela/subconsulta ou chave de array/coleção (conferido à mão)',
    ('app/Http/Controllers/Api/V1/Public/FavoriteController.php', "coluna 'transit_line_id' não existe em transit_lines"): 'falso positivo: coluna de outra tabela/subconsulta ou chave de array/coleção (conferido à mão)',
    ('app/Http/Controllers/Api/V1/Gambiras/GambirasPublicController.php', "coluna 'status' não existe em gambira_favorites"): 'falso positivo: coluna de outra tabela/subconsulta ou chave de array/coleção (conferido à mão)',
    ('app/Http/Controllers/Api/V1/Gambiras/GambirasPublicController.php', "coluna 'id' não existe em gambira_favorites"): 'falso positivo: coluna de outra tabela/subconsulta ou chave de array/coleção (conferido à mão)',
    ('app/Http/Controllers/Api/V1/Cursos/CoursesController.php', 'usa ->distinct(): confira que nenhuma coluna json entra no SELECT (json não tem igualdade no PostgreSQL)'): 'pluck de uma coluna de texto; sem json no SELECT',
    ('app/Http/Controllers/Api/V1/Public/VehicleCatalogController.php', 'usa ->distinct(): confira que nenhuma coluna json entra no SELECT (json não tem igualdade no PostgreSQL)'): 'pluck de uma coluna de texto; sem json no SELECT',
}


tables: dict[str, dict] = {}
order: list[str] = []
uniques: dict[str, list[tuple]] = defaultdict(list)
fks: list[tuple] = []
problems: list[dict] = []


def add(kind, where, msg, sev='erro'):
    problems.append({'sev': sev, 'kind': kind, 'where': where, 'msg': msg})


def strip_comments(s: str) -> str:
    s = re.sub(r'/\*.*?\*/', '', s, flags=re.S)
    return re.sub(r'(?m)(^|[^:])//.*$', r'\1', s)


def blocks(src: str):
    """Schema::create/table('x', function (Blueprint $v) { ... }) → (op, table, var, body)."""
    for m in re.finditer(r"Schema::(create|table)\('([a-z0-9_]+)',\s*function\s*\(Blueprint\s+\$(\w+)\)(?:\s*use\s*\([^)]*\))?\s*\{", src):
        i, depth = m.end(), 1
        while i < len(src) and depth:
            depth += {'{': 1, '}': -1}.get(src[i], 0)
            i += 1
        yield m.group(1), m.group(2), m.group(3), src[m.end():i - 1]


def expand(src: str) -> str:
    """Inline de métodos auxiliares (private function x(Blueprint $t)) e de Schema::create($nome) em foreach."""
    helpers = {}
    for m in re.finditer(r'(?:private|protected)\s+function\s+(\w+)\(Blueprint\s+\$(\w+)\)[^{]*\{', src):
        i, depth = m.end(), 1
        while depth:
            depth += {'{': 1, '}': -1}.get(src[i], 0)
            i += 1
        helpers[m.group(1)] = (m.group(2), src[m.end():i - 1])
    for name, (hv, body) in helpers.items():
        src = re.sub(r'\$this->' + name + r'\(\$(\w+)\);', lambda mm: body.replace('$' + hv + '->', '$' + mm.group(1) + '->'), src)
    def loop_tables(mm):
        names, var, rest = re.findall(r"'([a-z0-9_]+)'", mm.group(1)), mm.group(2), mm.group(3)
        return ''.join(rest.replace('Schema::create($' + var + ',', "Schema::create('" + n + "',", 1) for n in names)
    while True:
        mm = re.search(r"foreach\s*\(\[([^\]]*)\]\s+as\s+\$(\w+)\)\s*\{\s*(?=Schema::create\(\$\2,)", src)
        if not mm:
            break
        i, depth = mm.end(), 1
        while depth:
            depth += {'{': 1, '}': -1}.get(src[i], 0)
            i += 1
        inner = src[mm.end():i - 1]
        names, var = re.findall(r"'([a-z0-9_]+)'", mm.group(1)), mm.group(2)
        src = src[:mm.start()] + ''.join(inner.replace('Schema::create($' + var + ',', "Schema::create('" + n + "',", 1) for n in names) + src[i:]
    def loop_cols(mm):
        names, var, body = re.findall(r"'([a-z0-9_]+)'", mm.group(1)), mm.group(2), mm.group(3)
        return ';\n'.join(re.sub(r'\(\$' + var + r'\b', "('" + n + "'", body).strip().rstrip(';') for n in names) + ';\n'
    src = re.sub(r"foreach\s*\(\[([^\]]*)\]\s+as\s+\$(\w+)\)\s*\{([^{}]*)\}", loop_cols, src)
    return src


def parse_migrations():
    for f in sorted(os.listdir(MIG)):
        src = expand(strip_comments(open(os.path.join(MIG, f)).read()))
        up = src.split('public function down')[0]
        for op, tbl, var, body in blocks(up):
            if op == 'create':
                if tbl in tables:
                    add('schema', f, f"tabela {tbl} criada duas vezes")
                tables[tbl] = {'cols': {}, 'file': f}
                order.append(tbl)
            elif tbl not in tables:
                add('schema', f, f"Schema::table('{tbl}') antes de a tabela existir")
                continue
            cols = tables[tbl]['cols']
            for st in re.split(r';\s*\n', body):
                st = st.strip()
                mm = re.match(r'\$' + var + r'->(\w+)\((.*?)\)(.*)$', st, flags=re.S)
                if not mm:
                    continue
                meth, args, rest = mm.group(1), mm.group(2), mm.group(3)
                names = re.findall(r"'([a-z0-9_]+)'", args)
                nullable = '->nullable(' in rest
                if meth == 'id':
                    cols['id'] = {'type': 'id'}
                elif meth == 'timestamps':
                    cols['created_at'] = cols['updated_at'] = {'type': 'timestamp', 'nullable': True}
                elif meth == 'softDeletes':
                    cols['deleted_at'] = {'type': 'timestamp', 'nullable': True}
                elif meth == 'rememberToken':
                    cols['remember_token'] = {'type': 'string', 'nullable': True}
                elif meth in ('morphs', 'nullableMorphs'):
                    cols[names[0] + '_type'] = {'type': 'string'}
                    cols[names[0] + '_id'] = {'type': 'unsignedBigInteger'}
                elif meth in ('dropColumn',):
                    for n in names:
                        cols.pop(n, None)
                elif meth == 'dropConstrainedForeignId':
                    cols.pop(names[0], None)
                elif meth == 'unique':
                    uniques[tbl].append(tuple(names))
                elif meth == 'primary':
                    uniques[tbl].append(tuple(names))
                elif meth in ('index', 'dropIndex', 'dropUnique', 'dropForeign', 'foreign'):
                    pass
                elif names:
                    length = re.search(r"'[a-z0-9_]+',\s*(\d+)", args)
                    cols[names[0]] = {'type': meth, 'nullable': nullable, 'len': int(length.group(1)) if length else None}
                    if '->unique(' in rest:
                        uniques[tbl].append((names[0],))
                    c = re.search(r"->constrained\((?:'([a-z0-9_]+)')?", rest)
                    if c:
                        target = c.group(1) or plural(re.sub(r'_id$', '', names[0]))
                        fks.append((tbl, names[0], target, f))


def plural(word: str) -> str:
    irregular = {'media': 'media', 'person': 'people', 'child': 'children', 'datum': 'data', 'status': 'statuses', 'news': 'news', 'series': 'series'}
    for k, v in irregular.items():
        if word.endswith(k):
            return word[: -len(k)] + v
    if re.search(r'[^aeiou]y$', word):
        return word[:-1] + 'ies'
    if re.search(r'(s|x|z|ch|sh)$', word):
        return word + 'es'
    return word + 's'


def snake(name: str) -> str:
    return re.sub(r'(?<!^)(?=[A-Z])', '_', name).lower()


def infer_table(cls: str) -> str:
    parts = snake(cls).split('_')
    parts[-1] = plural(parts[-1])
    return '_'.join(parts)


def php_array(src: str, start: int) -> str:
    i, depth = src.index('[', start), 0
    j = i
    while j < len(src):
        depth += {'[': 1, ']': -1}.get(src[j], 0)
        if depth == 0:
            return src[i:j + 1]
        j += 1
    return ''


models: dict[str, dict] = {}


def parse_models():
    for dp, _, fs in os.walk(APP):
        for fn in fs:
            if not fn.endswith('.php'):
                continue
            p = os.path.join(dp, fn)
            src = strip_comments(open(p).read())
            m = re.search(r'class (\w+) extends (Model|Authenticatable|Pivot)\b', src)
            if not m:
                continue
            cls = m.group(1)
            ns = re.search(r'namespace ([\w\\]+);', src).group(1)
            t = re.search(r"protected \$table\s*=\s*'([a-z0-9_]+)'", src)
            no_upd = re.search(r'const UPDATED_AT\s*=\s*null', src) is not None
            no_cre = re.search(r'const CREATED_AT\s*=\s*null', src) is not None
            info = {'no_upd': no_upd, 'no_cre': no_cre, 'cls': cls, 'fqcn': ns + '\\' + cls, 'file': os.path.relpath(p, ROOT), 'table': t.group(1) if t else infer_table(cls),
                    'timestamps': not re.search(r'public \$timestamps\s*=\s*false', src), 'soft': 'SoftDeletes' in src,
                    'fillable': [], 'casts': [], 'rels': [], 'src': src}
            fm = re.search(r'protected \$fillable\s*=', src)
            if fm:
                info['fillable'] = re.findall(r"'([a-z0-9_]+)'", php_array(src, fm.end()))
            cm = re.search(r'function casts\(\)[^{]*\{\s*return', src) or re.search(r'protected \$casts\s*=', src)
            if cm:
                info['casts'] = re.findall(r"'([a-z0-9_]+)'\s*=>", php_array(src, cm.end()))
            for r in re.finditer(r'->(belongsTo|hasMany|hasOne|belongsToMany)\((\w+)::class(?:,\s*\'([a-z0-9_]+)\')?(?:,\s*\'([a-z0-9_]+)\')?(?:,\s*\'([a-z0-9_]+)\')?', src):
                fn_name = re.findall(r'function (\w+)\(', src[:r.start()])
                info['rels'].append((fn_name[-1] if fn_name else '?', r.group(1), r.group(2), r.group(3), r.group(4), r.group(5)))
            models[ns + '\\' + cls] = info


def model_of(m, name):
    """Vários domínios têm models de mesmo nome (Store, Product): vale o `use` do arquivo, depois o mesmo namespace."""
    u = re.search(r'use ([\w\\]+\\' + name + r');', m['src'])
    same = m['fqcn'].rsplit('\\', 1)[0] + '\\' + name
    return models.get(u.group(1) if u else same)


def check_models():
    for m in sorted(models.values(), key=lambda x: x['fqcn']):
        cls = m['cls']
        t = m['table']
        if t not in tables:
            add('model', m['file'], f"{cls}: tabela '{t}' não existe nas migrações")
            continue
        cols = tables[t]['cols']
        for c in m['fillable']:
            if c not in cols:
                add('model', m['file'], f"{cls}: $fillable '{c}' não existe em {t}")
        for c in m['casts']:
            if c not in cols:
                add('model', m['file'], f"{cls}: cast '{c}' não existe em {t}")
        need = [c for c, skip in (('created_at', m['no_cre']), ('updated_at', m['no_upd'])) if not skip]
        if m['timestamps'] and any(c not in cols for c in need):
            add('model', m['file'], f"{cls}: model usa timestamps, mas {t} não tem created_at/updated_at (insert vai falhar)")
        if m['soft'] and 'deleted_at' not in cols:
            add('model', m['file'], f"{cls}: SoftDeletes sem deleted_at em {t}")
        for name, kind, other, a, b, c in m['rels']:
            o = model_of(m, other)
            if not o or o['table'] not in tables:
                continue
            ot = o['table']
            if kind == 'belongsTo':
                fk = a or (snake(name) + '_id')
                if fk not in cols:
                    add('relação', m['file'], f"{cls}::{name}() belongsTo usa '{fk}', que não existe em {t}")
            elif kind in ('hasMany', 'hasOne'):
                fk = a or (snake(cls) + '_id')
                if fk not in tables[ot]['cols']:
                    add('relação', m['file'], f"{cls}::{name}() {kind} espera '{fk}' em {ot}, que não existe")
            elif kind == 'belongsToMany':
                pivot = a or '_'.join(sorted([snake(cls), snake(other)]))
                if pivot not in tables:
                    add('relação', m['file'], f"{cls}::{name}() belongsToMany: tabela pivô '{pivot}' não existe")
                else:
                    for k in (b, c):
                        if k and k not in tables[pivot]['cols']:
                            add('relação', m['file'], f"{cls}::{name}(): coluna '{k}' não existe no pivô {pivot}")


COL_METHODS = r'(?:where|orWhere|whereIn|whereNotIn|whereNull|whereNotNull|orderBy|orderByDesc|orderByDescNullsLast|groupBy|pluck|value|increment|decrement|whereDate|latest|oldest|whereBetween|whereLikeText|orWhereLikeText|sum|avg|max|min|whereColumn)'


def statements(src):
    for st in re.split(r';', src):
        yield st


def check_queries():
    for dp, _, fs in os.walk(APP):
        for fn in fs:
            if not fn.endswith('.php'):
                continue
            p = os.path.join(dp, fn)
            rel = os.path.relpath(p, ROOT)
            src = strip_comments(open(p).read())
            imported = {m['cls']: m for c, m in ((x['cls'], x) for x in models.values()) if re.search(r'\buse\s+' + re.escape(m['fqcn']) + r';', src) or (rel.startswith(os.path.dirname(m['file'])) and re.search(r'\b' + c + r'::', src))}
            # 1) 'tabela.coluna'
            for line in src.split('\n'):
                if 'hasPermission' in line or '->log(' in line or 'can(' in line:
                    continue
                if not re.search(r'->(?:' + COL_METHODS[3:-1] + r'|select|addSelect|join|leftJoin|on|orOn|having|update|whereRaw|orderByRaw|selectRaw|count)\(', line):
                    continue
                for t, c in re.findall(r"'([a-z][a-z0-9_]+)\.([a-z][a-z0-9_]*)'", line):
                    if t in tables and c not in tables[t]['cols'] and c != '*':
                        add('consulta', rel, f"coluna {t}.{c} não existe")
            for st in statements(src):
                # 2) DB::table('x') ... ->where('col'
                mt = re.search(r"DB::table\('([a-z0-9_]+)'\)", st)
                tbl = mt.group(1) if mt else None
                if mt and tbl not in tables:
                    add('consulta', rel, f"DB::table('{tbl}'): tabela não existe")
                    continue
                if not tbl:
                    mm = re.match(r"\s*(?:return\s+|\$\w+\s*=\s*)?(?:\(?\s*)?(\w+)::(?:query\(\)->|withTrashed\(\)->)?(?:" + COL_METHODS[3:-1] + r'|create|firstOrCreate|updateOrCreate|where)\b', st)
                    if mm and mm.group(1) in imported:
                        tbl = imported[mm.group(1)]['table']
                if not tbl or tbl not in tables:
                    continue
                # para no primeiro join/with/relação aninhada (colunas passam a ser de outras tabelas)
                cut = re.split(r'->(?:join|leftJoin|rightJoin|whereHas|orWhereHas|with|withCount|fromSub|joinSub|whereExists|selectRaw|addSelect)\(|fn\s*\(', st)[0]
                for c in re.findall(r"->" + COL_METHODS + r"\('([a-z][a-z0-9_]*)'", cut):
                    if c not in tables[tbl]['cols']:
                        add('consulta', rel, f"coluna '{c}' não existe em {tbl}", sev='verificar')
                # chaves de create/update/insert diretos ([ 'col' => ...])
                mk = re.search(r'->(?:update|insert|insertOrIgnore|insertGetId)\(\s*\[', cut) or re.search(r'::(?:create|forceCreate)\(\s*\[', cut)
                if mk:
                    arr = php_array(cut, mk.end() - 1)
                    if not arr.lstrip('[').lstrip().startswith('['):
                        for c in re.findall(r"^\s*'([a-z][a-z0-9_]*)'\s*=>|,\s*'([a-z][a-z0-9_]*)'\s*=>|\[\s*'([a-z][a-z0-9_]*)'\s*=>", arr, flags=re.M):
                            c = next(x for x in c if x)
                            if c not in tables[tbl]['cols']:
                                add('consulta', rel, f"gravação em {tbl}: coluna '{c}' não existe", sev='verificar')


def check_validation():
    """Regras exists:/unique: e Rule::exists/unique apontando para tabela e coluna que existem."""
    for dp, _, fs in os.walk(APP):
        for fn in fs:
            if not fn.endswith('.php'):
                continue
            p = os.path.join(dp, fn)
            rel = os.path.relpath(p, ROOT)
            src = open(p).read()
            refs = re.findall(r"'(?:exists|unique):([a-z0-9_]+)(?:,([a-z0-9_]+))?", src)
            refs += re.findall(r"Rule::(?:exists|unique)\('([a-z0-9_]+)'(?:,\s*'([a-z0-9_]+)')?", src)
            for t, c in refs:
                if t not in tables:
                    add('validação', rel, f"regra exists/unique usa tabela '{t}', que não existe")
                elif c and c not in tables[t]['cols']:
                    add('validação', rel, f"regra exists/unique usa {t}.{c}, que não existe")


def check_fks():
    for t, col, target, f in fks:
        if target not in tables:
            add('fk', f, f"{t}.{col} → constrained('{target}'): tabela não existe")
        elif tables[target]['file'] > f:
            add('fk', f, f"{t}.{col} → {target}: tabela de destino é criada depois")


def check_pg():
    # inteiros sem sinal no MySQL viram com sinal no PostgreSQL: procurar valores acima do limite
    for t, info in tables.items():
        for c, d in info['cols'].items():
            lim = PG_INT_MAX.get(d.get('type', ''))
            if lim == 32767:
                info.setdefault('small', []).append(c)
    src_all = {}
    for dp, _, fs in os.walk(APP):
        for fn in fs:
            if fn.endswith('.php'):
                p = os.path.join(dp, fn)
                src_all[os.path.relpath(p, ROOT)] = open(p).read()
    for rel, s in src_all.items():
        for m in re.finditer(r"'([a-z_]+)'\s*=>\s*[^,\n]*?\b(\d{5,})\b", s):
            col, n = m.group(1), int(m.group(2))
            for t, info in tables.items():
                if col in info.get('small', []) and n > 32767:
                    add('postgres', rel, f"'{col}' recebe {n}, mas {t}.{col} vira smallint no PostgreSQL (máx. 32767)")
        for m in re.finditer(r"'(max|between):[^']*?(\d{5,})'", s):
            pass
        # json: DISTINCT / GROUP BY / igualdade
        if re.search(r'->distinct\(\)', s):
            add('postgres', rel, "usa ->distinct(): confira que nenhuma coluna json entra no SELECT (json não tem igualdade no PostgreSQL)", sev='verificar')
    json_cols = {(t, c) for t, i in tables.items() for c, d in i['cols'].items() if d.get('type') == 'json'}
    for rel, s in src_all.items():
        for t, c in json_cols:
            if re.search(r"->(where|groupBy|orderBy)\('" + c + r"'\s*,\s*(?!'(like|ilike)')", s) and f"'{t}'" in s:
                add('postgres', rel, f"comparação/agrupamento direto na coluna json {t}.{c}", sev='verificar')
    # upsert: índice único das colunas de conflito
    for rel, s in src_all.items():
        for m in re.finditer(r"DB::table\('([a-z0-9_]+)'\)->upsert\(.*?\],\s*\[([^\]]*)\]", s, flags=re.S):
            t = m.group(1)
            keys = tuple(re.findall(r"'([a-z0-9_]+)'", m.group(2)))
            if t in tables and keys not in uniques[t] and set(keys) != {'id'}:
                add('postgres', rel, f"upsert em {t} por {keys} sem índice único com essas colunas (PostgreSQL exige)")


def main():
    parse_migrations()
    parse_models()
    check_models()
    check_queries()
    check_fks()
    check_validation()
    check_pg()
    seen, out, reviewed = set(), [], []
    for p in problems:
        k = (p['kind'], p['where'], p['msg'])
        if k not in seen:
            seen.add(k)
            if (p['where'], p['msg']) in REVIEWED:
                reviewed.append(p)
            else:
                out.append(p)
    if '--json' in sys.argv:
        print(json.dumps({'tables': len(tables), 'models': len(models), 'problems': out}, ensure_ascii=False, indent=1))
        return
    print(f"Tabelas: {len(tables)} · Models: {len(models)} · Chaves estrangeiras: {len(fks)} · Achados novos: {len(out)} · Já conferidos: {len(reviewed)}")
    for p in sorted(out, key=lambda x: (x['sev'] != 'erro', x['kind'], x['where'])):
        print(f"[{p['sev']}] {p['kind']:9} {p['where']}: {p['msg']}")


if __name__ == '__main__':
    main()
