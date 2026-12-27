<?php

use App\Domains\Tv\Services\TvImages;
use App\Http\Controllers\Api\V1\Admin\BarbeariaAdminController;
use App\Http\Controllers\Api\V1\Admin\BotecosAdminController;
use App\Http\Controllers\Api\V1\Admin\BotecosContestController;
use App\Http\Controllers\Api\V1\Admin\BrandSettingsController;
use App\Http\Controllers\Api\V1\Admin\BusStopController;
use App\Http\Controllers\Api\V1\Admin\CarangosModerationController;
use App\Http\Controllers\Api\V1\Admin\ChatModerationController;
use App\Http\Controllers\Api\V1\Admin\CompanyAlertRuleController;
use App\Http\Controllers\Api\V1\Admin\CompanyController;
use App\Http\Controllers\Api\V1\Admin\CompanyMemberController;
use App\Http\Controllers\Api\V1\Admin\CompanyMessageController;
use App\Http\Controllers\Api\V1\Admin\CompanyOperationsController;
use App\Http\Controllers\Api\V1\Admin\CoursesAdminController;
use App\Http\Controllers\Api\V1\Admin\CulturaAdminController;
use App\Http\Controllers\Api\V1\Admin\CulturaNewsAdminController;
use App\Http\Controllers\Api\V1\Admin\DashboardController;
use App\Http\Controllers\Api\V1\Admin\DataManagementController;
use App\Http\Controllers\Api\V1\Admin\DeliveryAdminController;
use App\Http\Controllers\Api\V1\Admin\DeliveryCommercialController;
use App\Http\Controllers\Api\V1\Admin\EventosAdminController;
use App\Http\Controllers\Api\V1\Admin\FleetMonitorController;
use App\Http\Controllers\Api\V1\Admin\GambirasModerationController;
use App\Http\Controllers\Api\V1\Admin\GoogleSettingsController;
use App\Http\Controllers\Api\V1\Admin\MarcenariaAdminController;
use App\Http\Controllers\Api\V1\Admin\MarketingSettingsController;
use App\Http\Controllers\Api\V1\Admin\MecanicosAdminController;
use App\Http\Controllers\Api\V1\Admin\MeetingController;
use App\Http\Controllers\Api\V1\Admin\MessengerModerationController;
use App\Http\Controllers\Api\V1\Admin\ModerationSettingsController;
use App\Http\Controllers\Api\V1\Admin\MotoristaAdminController;
use App\Http\Controllers\Api\V1\Admin\NewsAdminController;
use App\Http\Controllers\Api\V1\Admin\NewsAiController;
use App\Http\Controllers\Api\V1\Admin\OccurrenceModerationController;
use App\Http\Controllers\Api\V1\Admin\PendingWorkController;
use App\Http\Controllers\Api\V1\Admin\PresentationVideosController;
use App\Http\Controllers\Api\V1\Admin\ProsAdminController;
use App\Http\Controllers\Api\V1\Admin\RadioAudienceController;
use App\Http\Controllers\Api\V1\Admin\RadioAzuraCastController;
use App\Http\Controllers\Api\V1\Admin\RadioLibraryController;
use App\Http\Controllers\Api\V1\Admin\RadioReportsController;
use App\Http\Controllers\Api\V1\Admin\RadioServicesController;
use App\Http\Controllers\Api\V1\Admin\RadioStationsController;
use App\Http\Controllers\Api\V1\Admin\RealEstateModerationController;
use App\Http\Controllers\Api\V1\Admin\ScheduleController;
use App\Http\Controllers\Api\V1\Admin\SystemHealthController;
use App\Http\Controllers\Api\V1\Admin\TrackerDeviceController;
use App\Http\Controllers\Api\V1\Admin\TransitLineController;
use App\Http\Controllers\Api\V1\Admin\TvAdminController;
use App\Http\Controllers\Api\V1\Admin\TvGridController;
use App\Http\Controllers\Api\V1\Admin\TvSetupController;
use App\Http\Controllers\Api\V1\Admin\TvUploadController;
use App\Http\Controllers\Api\V1\Admin\VehicleController;
use App\Http\Controllers\Api\V1\Advertising\AdsController;
use App\Http\Controllers\Api\V1\Advertising\AdvertiserController;
use App\Http\Controllers\Api\V1\Advertising\CommercialAdminController;
use App\Http\Controllers\Api\V1\Advertising\MarketplaceController;
use App\Http\Controllers\Api\V1\Advertising\PaymentWebhookController;
use App\Http\Controllers\Api\V1\Auth\AccountController;
use App\Http\Controllers\Api\V1\Auth\ConnectController;
use App\Http\Controllers\Api\V1\Auth\DevEmailLoginController;
use App\Http\Controllers\Api\V1\Auth\GeminiOAuthController;
use App\Http\Controllers\Api\V1\Auth\GoogleAuthController;
use App\Http\Controllers\Api\V1\Auth\PasswordLinkController;
use App\Http\Controllers\Api\V1\Barbeiros\BarbeirosController;
use App\Http\Controllers\Api\V1\Barbeiros\BarbeirosHooksController;
use App\Http\Controllers\Api\V1\Barbeiros\BarbeirosPanelController;
use App\Http\Controllers\Api\V1\Botecos\BotecosController;
use App\Http\Controllers\Api\V1\Botecos\BotecosJurorController;
use App\Http\Controllers\Api\V1\Botecos\BotecosPanelController;
use App\Http\Controllers\Api\V1\Carangos\CarangosMeController;
use App\Http\Controllers\Api\V1\Carangos\CarangosPublicController;
use App\Http\Controllers\Api\V1\Carangos\CarEventsController;
use App\Http\Controllers\Api\V1\Cultura\CulturaMeController;
use App\Http\Controllers\Api\V1\Cultura\CulturaProjectsController;
use App\Http\Controllers\Api\V1\Cultura\CulturaPublicController;
use App\Http\Controllers\Api\V1\Cursos\CoursesController;
use App\Http\Controllers\Api\V1\Delivery\DeliveryAccountController;
use App\Http\Controllers\Api\V1\Delivery\DeliveryController;
use App\Http\Controllers\Api\V1\Delivery\DeliveryCourierController;
use App\Http\Controllers\Api\V1\Delivery\DeliveryHooksController;
use App\Http\Controllers\Api\V1\Delivery\DeliveryOrdersController;
use App\Http\Controllers\Api\V1\Delivery\DeliveryPanelController;
use App\Http\Controllers\Api\V1\Eventos\EventosMeController;
use App\Http\Controllers\Api\V1\Eventos\EventosPublicController;
use App\Http\Controllers\Api\V1\Gambiras\GambirasMeController;
use App\Http\Controllers\Api\V1\Gambiras\GambirasPublicController;
use App\Http\Controllers\Api\V1\Internal\WhatsappCrmController;
use App\Http\Controllers\Api\V1\Marceneiro\MarceneiroAssistantController;
use App\Http\Controllers\Api\V1\Marceneiro\MarceneiroCommentController;
use App\Http\Controllers\Api\V1\Marceneiro\MarceneiroCommerceController;
use App\Http\Controllers\Api\V1\Marceneiro\MarceneiroCrmController;
use App\Http\Controllers\Api\V1\Marceneiro\MarceneiroDigitalController;
use App\Http\Controllers\Api\V1\Marceneiro\MarceneiroErpController;
use App\Http\Controllers\Api\V1\Marceneiro\MarceneiroFinanceController;
use App\Http\Controllers\Api\V1\Marceneiro\MarceneiroLogisticsController;
use App\Http\Controllers\Api\V1\Marceneiro\MarceneiroMachineController;
use App\Http\Controllers\Api\V1\Marceneiro\MarceneiroMeController;
use App\Http\Controllers\Api\V1\Marceneiro\MarceneiroOpsController;
use App\Http\Controllers\Api\V1\Marceneiro\MarceneiroPanelController;
use App\Http\Controllers\Api\V1\Marceneiro\MarceneiroPcpController;
use App\Http\Controllers\Api\V1\Marceneiro\MarceneiroPeopleController;
use App\Http\Controllers\Api\V1\Marceneiro\MarceneiroPosController;
use App\Http\Controllers\Api\V1\Marceneiro\MarceneiroProductionController;
use App\Http\Controllers\Api\V1\Marceneiro\MarceneiroProjectController;
use App\Http\Controllers\Api\V1\Marceneiro\MarceneiroProposalController;
use App\Http\Controllers\Api\V1\Marceneiro\MarceneiroPublicController;
use App\Http\Controllers\Api\V1\Marceneiro\MarceneiroPurchasingController;
use App\Http\Controllers\Api\V1\Marceneiro\MarceneiroQualityController;
use App\Http\Controllers\Api\V1\Marceneiro\MarceneiroReportController;
use App\Http\Controllers\Api\V1\Marceneiro\MarceneiroStockController;
use App\Http\Controllers\Api\V1\Marceneiro\MarceneiroSupplyController;
use App\Http\Controllers\Api\V1\Marceneiro\MarceneiroSupportController;
use App\Http\Controllers\Api\V1\Mecanicos\MecanicosAgendaController;
use App\Http\Controllers\Api\V1\Mecanicos\MecanicosBookingController;
use App\Http\Controllers\Api\V1\Mecanicos\MecanicosController;
use App\Http\Controllers\Api\V1\Mecanicos\MecanicosPanelController;
use App\Http\Controllers\Api\V1\Messenger\MessengerController;
use App\Http\Controllers\Api\V1\Motorista\MotoristaDriverController;
use App\Http\Controllers\Api\V1\Motorista\MotoristaPublicController;
use App\Http\Controllers\Api\V1\Motorista\MotoristaRideController;
use App\Http\Controllers\Api\V1\Network\MediaController;
use App\Http\Controllers\Api\V1\Network\NetworkController;
use App\Http\Controllers\Api\V1\News\NewsPublicController;
use App\Http\Controllers\Api\V1\News\NewsTipController;
use App\Http\Controllers\Api\V1\Operational\DriverMessageController;
use App\Http\Controllers\Api\V1\Operational\DriverOverviewController;
use App\Http\Controllers\Api\V1\Operational\OccurrenceReportController;
use App\Http\Controllers\Api\V1\Operational\OperationalSessionController;
use App\Http\Controllers\Api\V1\Operational\OperatorContextController;
use App\Http\Controllers\Api\V1\Operational\TrackerPositionController;
use App\Http\Controllers\Api\V1\Operational\VehicleRequestController;
use App\Http\Controllers\Api\V1\Profissionais\ProsClientController;
use App\Http\Controllers\Api\V1\Profissionais\ProsMeController;
use App\Http\Controllers\Api\V1\Profissionais\ProsPublicController;
use App\Http\Controllers\Api\V1\Public\ArrivalController;
use App\Http\Controllers\Api\V1\Public\BrandController;
use App\Http\Controllers\Api\V1\Public\FavoriteController;
use App\Http\Controllers\Api\V1\Public\GeographyController;
use App\Http\Controllers\Api\V1\Public\HealthAgentController;
use App\Http\Controllers\Api\V1\Public\HealthController;
use App\Http\Controllers\Api\V1\Public\LineController;
use App\Http\Controllers\Api\V1\Public\LivePositionController;
use App\Http\Controllers\Api\V1\Public\MarketingPublicController;
use App\Http\Controllers\Api\V1\Public\OccurrenceController;
use App\Http\Controllers\Api\V1\Public\OnboardController;
use App\Http\Controllers\Api\V1\Public\PassengerAlertController;
use App\Http\Controllers\Api\V1\Public\PresentationController;
use App\Http\Controllers\Api\V1\Public\PublicConfigController;
use App\Http\Controllers\Api\V1\Public\StopWaitController;
use App\Http\Controllers\Api\V1\Public\TerminalController;
use App\Http\Controllers\Api\V1\Public\VehicleCatalogController;
use App\Http\Controllers\Api\V1\RadioController;
use App\Http\Controllers\Api\V1\RadioVideoController;
use App\Http\Controllers\Api\V1\RadioWeb\RadioChatController;
use App\Http\Controllers\Api\V1\RadioWeb\RadioListenController;
use App\Http\Controllers\Api\V1\RadioWeb\RadioOgController;
use App\Http\Controllers\Api\V1\RadioWeb\RadioPublicController;
use App\Http\Controllers\Api\V1\RealEstate\PropertyOwnerController;
use App\Http\Controllers\Api\V1\RealEstate\PropertyPublicController;
use App\Http\Controllers\Api\V1\Tv\TvAccountController;
use App\Http\Controllers\Api\V1\Tv\TvController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function () {

    // ── Público (sem cadastro) ────────────────────────────────────────────
    Route::get('health', HealthController::class)->name('health');
    // Relatório do agente da VPS para a Saúde do Sistema (token próprio, não usa Sanctum)
    Route::post('internal/health/agent', HealthAgentController::class)->middleware('throttle:health-agent')->name('internal.health.agent');
    // WhatsApp CRM (ADR-086): token próprio, sem Sanctum
    Route::post('internal/whatsapp/order-status', [WhatsappCrmController::class, 'orderStatus'])->middleware('throttle:whatsapp-crm')->name('internal.whatsapp.order-status');
    Route::post('internal/whatsapp/customer', [WhatsappCrmController::class, 'customer'])->middleware('throttle:whatsapp-crm')->name('internal.whatsapp.customer');
    Route::get('config', PublicConfigController::class)->name('config');
    // Logo do site central, editada no painel
    Route::get('brand', BrandController::class)->middleware('throttle:120,1')->name('brand.show');
    // Vídeos da página de apresentação do site central (ADR-106)
    Route::get('presentation', PresentationController::class)->middleware('throttle:120,1')->name('presentation.show');
    // Integrações de marketing (ADR-089): IDs públicos por site e arquivos de verificação (Search Console, Bing)
    Route::get('marketing/tags/{site}', [MarketingPublicController::class, 'tags'])->where('site', '[a-z]+')->middleware('throttle:120,1')->name('marketing.tags.show');
    Route::get('marketing/verification/{file}', [MarketingPublicController::class, 'verification'])->where('file', '[A-Za-z0-9.]+')->middleware('throttle:60,1')->name('marketing.verification.show');
    Route::get('municipalities', [GeographyController::class, 'municipalities'])->name('municipalities.index');
    Route::get('geo/states', [GeographyController::class, 'states'])->name('geo.states');
    Route::get('geo/nearest', [GeographyController::class, 'nearest'])->middleware('throttle:30,1')->name('geo.nearest');
    Route::get('geo/states/{uf}/municipalities', [GeographyController::class, 'stateMunicipalities'])->where('uf', '[A-Za-z]{2}')->name('geo.states.municipalities');
    Route::get('lines', [LineController::class, 'index'])->name('lines.index');
    Route::get('lines/{line}', [LineController::class, 'show'])->name('lines.show');
    Route::get('live/vehicles', [LivePositionController::class, 'index'])->name('live.vehicles');
    Route::get('occurrences', [OccurrenceController::class, 'index'])->name('occurrences.index');
    Route::get('vehicles', [VehicleCatalogController::class, 'index'])->name('vehicles.index');
    Route::get('vehicles/filters', [VehicleCatalogController::class, 'filters'])->name('vehicles.filters');
    Route::get('vehicles/{vehicle}/onboard', [OnboardController::class, 'show'])->whereNumber('vehicle')->name('vehicles.onboard.show');
    Route::get('stops/{stop}/arrivals', ArrivalController::class)->whereNumber('stop')->name('stops.arrivals');
    Route::get('terminals', [TerminalController::class, 'index'])->name('terminals.index');
    Route::get('radio', [RadioController::class, 'show'])->name('radio.show');
    // Audiência da rádio (anônima; geolocalização só com consentimento)
    Route::prefix('radio/listen')->name('radio.listen.')->middleware('throttle:radio-listen')->group(function () {
        Route::post('/', [RadioListenController::class, 'start'])->name('start');
        Route::post('{id}/beat', [RadioListenController::class, 'beat'])->whereUuid('id')->name('beat');
        Route::post('{id}/end', [RadioListenController::class, 'end'])->whereUuid('id')->name('end');
    });
    // Site da rádio (radio.daquebrada.app.br): player, programação, pedidos e salas (leitura pública)
    Route::prefix('radio-web')->name('radio-web.')->middleware('throttle:radio-public')->group(function () {
        Route::get('stations', [RadioPublicController::class, 'stations'])->name('stations.index');
        // Câmera do locutor: o MediaMTX confere aqui a chave de transmissão (ADR-092)
        Route::post('video-auth', [RadioVideoController::class, 'auth'])->name('video.auth');
        Route::get('now', [RadioPublicController::class, 'now'])->name('now');
        Route::get('schedule', [RadioPublicController::class, 'schedule'])->name('schedule');
        Route::get('requests', [RadioPublicController::class, 'requestable'])->name('requests.index');
        Route::get('chat/rooms', [RadioChatController::class, 'rooms'])->name('chat.rooms.index');
        Route::get('chat/rooms/{room}/messages', [RadioChatController::class, 'messages'])->name('chat.messages.index');
        // Prévia de compartilhamento (Open Graph) — o Nginx do site da rádio encaminha só os robôs
        Route::get('og/sala/{slug}', [RadioOgController::class, 'room'])->where('slug', '[a-z0-9-]+')->name('og.room');
        Route::get('og/{page?}', [RadioOgController::class, 'page'])->where('page', '[a-z-]+')->name('og.page');
    });
    // Portal de notícias (noticias.daquebrada.app.br): leitura pública
    Route::prefix('news')->name('news.')->middleware('throttle:news-public')->group(function () {
        Route::get('home', [NewsPublicController::class, 'home'])->name('home');
        Route::get('categories', [NewsPublicController::class, 'categories'])->name('categories');
        Route::get('places', [NewsPublicController::class, 'places'])->name('places');
        Route::get('articles', [NewsPublicController::class, 'index'])->name('articles.index');
        Route::get('articles/{slug}', [NewsPublicController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('articles.show');
        Route::post('articles/{slug}/view', [NewsPublicController::class, 'view'])->where('slug', '[a-z0-9-]+')->name('articles.view');
        Route::get('feed.xml', [NewsPublicController::class, 'feed'])->name('feed');
        Route::get('og/pagina/{page}/{uf?}/{id?}', [NewsPublicController::class, 'ogStatic'])->where(['page' => '[a-z-]+', 'uf' => '[A-Za-z]{2}', 'id' => '[0-9]+'])->name('og.page');
        Route::get('og/editoria/{slug}', [NewsPublicController::class, 'ogCategory'])->where('slug', '[A-Za-z0-9_-]+')->name('og.category');
        Route::get('og/{slug}', [NewsPublicController::class, 'og'])->where('slug', '[a-z0-9-]+')->name('og');
    });
    // Rastreadores físicos (token próprio do aparelho, sem login de usuário)
    Route::post('trackers/positions', [TrackerPositionController::class, 'store'])->middleware('throttle:trackers')->name('trackers.positions');
    // Publicidade (veiculação pública) e Marketplace
    Route::middleware('throttle:ads')->group(function () {
        Route::get('ads', [AdsController::class, 'show'])->name('ads.show');
        Route::get('ads/list', [AdsController::class, 'list'])->name('ads.index');
        Route::post('ads/{creative}/impression', [AdsController::class, 'impression'])->name('ads.impression');
        Route::get('ads/{creative}/click', [AdsController::class, 'click'])->name('ads.click');
        Route::get('marketplace', [MarketplaceController::class, 'show'])->name('marketplace.show');
        Route::post('marketplace/click', [MarketplaceController::class, 'click'])->name('marketplace.click');
    });
    Route::post('payments/webhook', PaymentWebhookController::class)->name('payments.webhook');

    // Arquivos privados: só com URL assinada e não expirada
    Route::get('media/{attachment}', MediaController::class)->middleware('signed')->name('media.show');

    // Alertas e notificações do passageiro (anônimos, cabeçalho X-Device-Id)
    Route::middleware('throttle:alerts')->group(function () {
        Route::get('passenger-alerts', [PassengerAlertController::class, 'index'])->name('passenger-alerts.index');
        Route::post('passenger-alerts', [PassengerAlertController::class, 'store'])->name('passenger-alerts.store');
        Route::delete('passenger-alerts/{alert}', [PassengerAlertController::class, 'destroy'])->name('passenger-alerts.destroy');
        Route::get('notifications', [PassengerAlertController::class, 'notifications'])->name('notifications.index');
        Route::post('notifications/read', [PassengerAlertController::class, 'markRead'])->name('notifications.read');
        Route::post('push-subscriptions', [PassengerAlertController::class, 'subscribePush'])->name('push-subscriptions.store');
        Route::get('favorites', [FavoriteController::class, 'index'])->name('favorites.index');
        Route::post('favorites', [FavoriteController::class, 'store'])->name('favorites.store');
        Route::delete('favorites/{favorite}', [FavoriteController::class, 'destroy'])->name('favorites.destroy');
    });

    // "Estou no ponto" — anônimo, sem cadastro
    Route::middleware('throttle:stops')->group(function () {
        Route::post('stops/{stop}/waiting', [StopWaitController::class, 'store'])->name('stops.waiting.store');
        Route::delete('stops/waiting', [StopWaitController::class, 'destroy'])->name('stops.waiting.destroy');
        // "Estou neste ônibus" — anônimo
        Route::post('vehicles/{vehicle}/onboard', [OnboardController::class, 'store'])->whereNumber('vehicle')->name('vehicles.onboard.store');
        Route::delete('vehicles/onboard', [OnboardController::class, 'destroy'])->name('vehicles.onboard.destroy');
    });

    // ── Autenticação Google ───────────────────────────────────────────────
    Route::middleware('throttle:auth')->prefix('auth')->name('auth.')->group(function () {
        Route::get('google/redirect', [GoogleAuthController::class, 'redirect'])->name('google.redirect');
        Route::get('google/callback', [GoogleAuthController::class, 'callback'])->name('google.callback');
        Route::post('exchange', [GoogleAuthController::class, 'exchange'])->name('exchange');
        // Entrada por e-mail: ambiente local, ou senha para TEST_LOGIN_EMAILS (com o Google configurado, só o superadmin). 404 nos outros casos
        Route::get('dev-email', [DevEmailLoginController::class, 'show'])->name('dev-email.show');
        Route::post('dev-email', [DevEmailLoginController::class, 'store'])->middleware('throttle:5,1')->name('dev-email.store');
        // Cadastrar senha pelo link de uso único (php artisan auth:password-link)
        Route::get('password/{user}/{token}', [PasswordLinkController::class, 'show'])->whereNumber('user')->where('token', '[A-Za-z0-9]{64}')->name('password-link.show');
        Route::post('password/{user}/{token}', [PasswordLinkController::class, 'store'])->whereNumber('user')->where('token', '[A-Za-z0-9]{64}')->name('password-link.store');
    });
    // Conta central (ADR-090): troca do código, só de servidor para servidor (um IP por sistema, por isso o limite maior)
    Route::post('auth/connect/{client}/token', [ConnectController::class, 'token'])->where('client', '[a-z]+')->middleware('throttle:300,1')->name('auth.connect.token');
    // Retorno do Google ao conectar o Gemini da redação (state de uso único)
    Route::get('ai/google/callback', GeminiOAuthController::class)->middleware('throttle:auth')->name('ai.google.callback');

    // Imóveis da Quebrada — público (imoveis.daquebrada.app.br)
    Route::prefix('imoveis')->name('imoveis.')->middleware('throttle:imoveis-public')->controller(PropertyPublicController::class)->group(function () {
        Route::get('catalog', 'catalog')->name('catalog');
        Route::get('home', 'home')->name('home');
        Route::get('search', 'index')->name('search');
        Route::get('map', 'map')->name('map');
        Route::get('og/{id}', 'og')->whereNumber('id')->name('og');
        Route::get('{id}', 'show')->whereNumber('id')->name('show');
        Route::post('{id}/leads', 'lead')->whereNumber('id')->name('leads.store');
        Route::post('{id}/whatsapp', 'whatsapp')->whereNumber('id')->name('whatsapp');
        Route::post('{id}/report', 'report')->whereNumber('id')->name('report');
    });

    // Cultura da Quebrada — público (cultura.daquebrada.app.br)
    Route::prefix('cultura')->name('cultura.')->middleware('throttle:imoveis-public')->controller(CulturaPublicController::class)->group(function () {
        Route::get('catalog', 'catalog')->name('catalog');
        Route::get('home', 'home')->name('home');
        Route::get('artists', 'artists')->name('artists.index');
        Route::get('artists/facets', 'facets')->name('artists.facets');
        Route::get('news', 'news')->name('news.index');
        Route::get('news/sources', 'newsSources')->name('news.sources');
        Route::get('news/{item}/go', 'newsGo')->whereNumber('item')->name('news.go');
        Route::get('artists/{slug}', 'artist')->where('slug', '[a-z0-9-]+')->name('artists.show');
        Route::get('posts', 'posts')->name('posts.index');
        Route::get('posts/{id}', 'post')->whereNumber('id')->name('posts.show');
        Route::get('shows', 'shows')->name('shows.index');
        Route::get('shows/{id}', 'show')->whereNumber('id')->name('shows.show');
        Route::get('groups', 'groups')->name('groups.index');
        Route::get('groups/{slug}', 'group')->where('slug', '[a-z0-9-]+')->name('groups.show');
        Route::get('plans', 'plans')->name('plans');
        Route::get('og/post/{id}', 'ogPost')->whereNumber('id')->name('og.post');
        Route::get('og/grupo/{slug}', 'ogGroup')->where('slug', '[a-z0-9-]+')->name('og.group');
        Route::get('og/{slug}', 'og')->where('slug', '[a-z0-9-]+')->name('og');
    });

    // Agenda dos Antigos (Carangos) — público
    Route::prefix('carangos/events')->name('carangos.events.')->middleware('throttle:imoveis-public')->controller(CarEventsController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('feed', 'feed')->name('feed');
        Route::get('og/{id}', 'og')->whereNumber('id')->name('og');
        Route::get('{id}', 'show')->whereNumber('id')->name('show');
        Route::get('{id}/ics', 'ics')->whereNumber('id')->name('ics');
        Route::post('{id}/report', 'report')->whereNumber('id')->name('report');
    });

    // Profissionais da Quebrada — público (profissionais.daquebrada.app.br)
    Route::prefix('profissionais')->name('profissionais.')->middleware('throttle:imoveis-public')->controller(ProsPublicController::class)->group(function () {
        Route::get('catalog', 'catalog')->name('catalog');
        Route::get('home', 'home')->name('home');
        Route::get('search', 'searchPros')->name('search');
        Route::get('p/{slug}', 'profile')->where('slug', '[a-z0-9-]+')->name('profile');
        Route::get('p/{slug}/reviews', 'reviews')->where('slug', '[a-z0-9-]+')->name('profile.reviews');
        Route::get('p/{slug}/slots', 'slots')->where('slug', '[a-z0-9-]+')->name('profile.slots');
        Route::get('p/{slug}/timeline', 'timeline')->where('slug', '[a-z0-9-]+')->name('profile.timeline');
        Route::get('p/{slug}/whatsapp', 'whatsapp')->where('slug', '[a-z0-9-]+')->middleware('throttle:30,1')->name('profile.whatsapp');
        Route::get('og/{slug}', 'og')->where('slug', '[a-z0-9-]+')->name('og');
        Route::get('online', 'online')->middleware('throttle:60,1')->name('online');
        Route::get('by-place', 'byPlace')->name('by-place');
    });

    // Carangos da Quebrada — público (carangos.daquebrada.app.br)
    Route::prefix('carangos')->name('carangos.')->middleware('throttle:imoveis-public')->controller(CarangosPublicController::class)->group(function () {
        Route::get('catalog', 'catalog')->name('catalog');
        Route::get('home', 'home')->name('home');
        Route::get('search', 'index')->name('search');
        Route::get('models', 'models')->name('models');
        Route::get('compare', 'compare')->name('compare');
        Route::get('dealers/{userId}', 'dealer')->whereNumber('userId')->name('dealers.show');
        Route::get('og/{id}', 'og')->whereNumber('id')->name('og');
        // Tabela FIPE (serviço de terceiros, com cache; 503 se estiver desligada ou sem resposta)
        Route::middleware('throttle:60,1')->group(function () {
            Route::get('fipe/{type}/brands', 'fipeBrands')->whereIn('type', ['car', 'motorcycle', 'truck'])->name('fipe.brands');
            Route::get('fipe/{type}/brands/{brand}/models', 'fipeModels')->whereIn('type', ['car', 'motorcycle', 'truck'])->whereNumber('brand')->name('fipe.models');
            Route::get('fipe/{type}/brands/{brand}/models/{model}/years', 'fipeYears')->whereIn('type', ['car', 'motorcycle', 'truck'])->whereNumber(['brand', 'model'])->name('fipe.years');
            Route::get('fipe/{type}/brands/{brand}/models/{model}/years/{year}', 'fipePrice')->whereIn('type', ['car', 'motorcycle', 'truck'])->whereNumber(['brand', 'model'])->where('year', '\d{4,5}-\d')->name('fipe.price');
        });
        Route::get('{id}', 'show')->whereNumber('id')->name('show');
        Route::post('{id}/leads', 'lead')->whereNumber('id')->name('leads.store');
        Route::post('{id}/whatsapp', 'whatsapp')->whereNumber('id')->name('whatsapp');
        Route::post('{id}/report', 'report')->whereNumber('id')->name('report');
    });

    // Gambiras da Quebrada — público (gambiras.daquebrada.app.br)
    Route::prefix('gambiras')->name('gambiras.')->middleware('throttle:imoveis-public')->controller(GambirasPublicController::class)->group(function () {
        Route::get('catalog', 'catalog')->name('catalog');
        Route::get('home', 'home')->name('home');
        Route::get('search', 'index')->name('search');
        Route::get('og/{id}', 'og')->whereNumber('id')->name('og');
        Route::get('sellers/{userId}', 'seller')->whereNumber('userId')->name('sellers.show');
        Route::get('{id}', 'show')->whereNumber('id')->name('show');
        Route::post('{id}/report', 'report')->whereNumber('id')->name('report');
    });

    // ── Cursos da Quebrada (ADR-053) ──────────────────────────────────────
    Route::prefix('cursos')->name('cursos.')->controller(CoursesController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('og/{slug}', 'og')->where('slug', '[a-z0-9-]+')->name('og');
        Route::get('{slug}', 'show')->where('slug', '(?!meus$)[a-z0-9-]+')->name('show');
    });

    // ── Eventos da Quebrada (ADR-056) ─────────────────────────────────────
    Route::prefix('eventos')->name('eventos.')->controller(EventosPublicController::class)->group(function () {
        Route::get('catalog', 'catalog')->name('catalog');
        Route::get('home', 'home')->name('home');
        Route::get('coberturas', 'coverages')->name('coverages');
        Route::get('coberturas/{slug}', 'coverage')->where('slug', '[a-z0-9-]+')->name('coverage');
        Route::get('coberturas/{slug}/fotos', 'photos')->where('slug', '[a-z0-9-]+')->name('photos');
        Route::get('coberturas/{slug}/comentarios', 'comments')->where('slug', '[a-z0-9-]+')->name('comments');
        Route::get('agenda', 'agenda')->name('agenda');
        Route::get('agenda/{slug}', 'event')->where('slug', '[a-z0-9-]+')->name('event');
        Route::get('parceiros/{slug}', 'partner')->where('slug', '[a-z0-9-]+')->name('partner');
        Route::get('fotos/{id}/baixar', 'download')->whereNumber('id')->name('download');
        Route::post('remocao', 'removal')->middleware('throttle:20,60')->name('removal');
        Route::get('og/{type}/{slug}', 'og')->where(['type' => 'cobertura|evento', 'slug' => '[a-z0-9-]+'])->name('og');
        Route::get('og-img/{id}.jpg', 'ogImage')->whereNumber('id')->name('og-img');
    });

    // ── Marceneiros da Quebrada (ADR-063) ─────────────────────────────────
    // ERP Fase 5B (ADR-079): proposta e contrato pelo link (sem login; só o token)
    Route::prefix('marceneiro')->name('marceneiro.public_docs.')->controller(MarceneiroProposalController::class)->group(function () {
        Route::get('proposta/{token}', 'publicQuote')->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:60,1')->name('quote');
        Route::post('proposta/{token}/decisao', 'decide')->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:10,1')->name('quote.decide');
        Route::get('contrato/{token}', 'publicContract')->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:60,1')->name('contract');
        Route::post('contrato/{token}/assinar', 'signContract')->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:10,1')->name('contract.sign');
    });
    Route::prefix('marceneiro')->name('marceneiro.')->controller(MarceneiroPublicController::class)->group(function () {
        Route::get('catalog', 'catalog')->name('catalog');
        Route::get('busca', 'search')->middleware('throttle:90,1')->name('search');
        Route::get('destaques', 'highlights')->name('highlights');
        Route::get('profissionais/{slug}', 'show')->where('slug', '[a-z0-9-]+')->name('show');
        Route::get('profissionais/{slug}/portfolio', 'portfolio')->where('slug', '[a-z0-9-]+')->name('portfolio');
        Route::get('profissionais/{slug}/avaliacoes', 'reviews')->where('slug', '[a-z0-9-]+')->name('reviews');
        Route::get('profissionais/{slug}/sobras', 'offcuts')->where('slug', '[a-z0-9-]+')->name('offcuts');
        Route::get('profissionais/{slug}/horarios', 'slots')->where('slug', '[a-z0-9-]+')->name('slots');
    });
    Route::prefix('marceneiro')->name('marceneiro.')->controller(MarceneiroDigitalController::class)->group(function () {
        Route::get('projetos-digitais', 'catalog')->middleware('throttle:90,1')->name('digital.catalog');
        Route::get('projetos-digitais/{slug}', 'show')->where('slug', '[a-z0-9-]+')->name('digital.show');
        // link assinado e com validade curta: a assinatura é a credencial (sem token no navegador)
        Route::get('projetos-digitais/download/{order}/{file}', 'download')->whereNumber('order')->whereUuid('file')->middleware(['signed', 'throttle:30,1'])->name('digital.download');
    });
    Route::prefix('marceneiro')->name('marceneiro.')->controller(MarceneiroProjectController::class)->group(function () {
        Route::get('biblioteca', 'library')->name('library');
        Route::post('assistente', 'assistant')->middleware('throttle:20,1')->name('assistant');
    });
    Route::prefix('marceneiro/mercadopago')->name('marceneiro.mp.')->controller(MarceneiroCommerceController::class)->group(function () {
        Route::get('retorno', 'oauthReturn')->middleware('throttle:30,1')->name('return');
        Route::post('webhook', 'webhook')->middleware('throttle:300,1')->name('webhook');
    });

    // ── Motorista da Quebrada (ADR-059) ───────────────────────────────────
    Route::prefix('motorista')->name('motorista.')->controller(MotoristaPublicController::class)->group(function () {
        Route::get('catalog', 'catalog')->name('catalog');
        Route::get('radar', 'radar')->middleware('throttle:120,1')->name('radar');
        Route::get('geo/autocomplete', 'autocomplete')->middleware('throttle:90,1')->name('geo.autocomplete');
        Route::get('geo/place/{id}', 'place')->where('id', '[A-Za-z0-9_-]+')->middleware('throttle:60,1')->name('geo.place');
        Route::get('geo/reverse', 'reverse')->middleware('throttle:60,1')->name('geo.reverse');
        Route::get('viagem/{token}', 'shared')->where('token', '[A-Za-z0-9]{32}')->middleware('throttle:120,1')->name('shared');
        Route::get('promocoes', 'promos')->name('promos');
        Route::get('mercadopago/callback', 'mpCallback')->middleware('throttle:30,1')->name('mp.callback');
    });

    // ─── Delivery Food da Quebrada (ADR-107): vitrine, página da loja, cotação, prévia de link, sitemap e Mercado Pago. Limite próprio: muita gente do bairro sai pelo mesmo IP da operadora ───
    Route::prefix('delivery')->name('delivery.')->withoutMiddleware('throttle:api')->middleware('throttle:1200,1,delivery')->group(function () {
        Route::controller(DeliveryController::class)->group(function () {
            Route::get('catalogo', 'catalog')->name('catalog');
            Route::get('inicio', 'home')->middleware('throttle:600,1,dl-home')->name('home');
            Route::get('lojas', 'search')->middleware('throttle:600,1,dl-search')->name('stores.index');
            Route::get('produtos', 'products')->middleware('throttle:600,1,dl-products')->name('products.index');
            Route::get('mapa', 'map')->middleware('throttle:300,1,dl-map')->name('map');
            Route::get('cidades/{slug}', 'city')->where('slug', '[a-z0-9-]+')->name('cities.show');
            Route::get('bairros', 'neighborhoods')->name('neighborhoods');
            Route::get('cupons', 'coupons')->name('coupons');
            Route::prefix('lojas/{slug}')->where(['slug' => '[a-z0-9-]+'])->name('stores.')->group(function () {
                Route::get('/', 'show')->name('show');
                Route::get('avaliacoes', 'reviews')->name('reviews');
                Route::post('cotacao', 'quote')->middleware('throttle:600,1,dl-quote')->name('quote');
                Route::post('toque', 'touch')->middleware('throttle:600,1,dl-touch')->name('touch');
                Route::get('ir/{target}', 'go')->whereIn('target', ['whatsapp', 'rota'])->middleware('throttle:300,1,dl-go')->name('go');
            });
            Route::get('og/loja/{slug}', 'ogStore')->where('slug', '[a-z0-9-]+')->name('og.store');
            Route::get('og/cidade/{slug}', 'ogCity')->where('slug', '[a-z0-9-]+')->name('og.city');
            Route::get('og/categoria/{slug}', 'ogCategory')->where('slug', '[a-z0-9-]+')->name('og.category');
            Route::get('sitemap.xml', 'sitemap')->name('sitemap');
        });
    });
    // Fora do limite geral: o Mercado Pago manda muitos avisos do mesmo endereço
    Route::controller(DeliveryHooksController::class)->prefix('delivery/mercadopago')->name('delivery.mercadopago.')->withoutMiddleware('throttle:api')->group(function () {
        Route::post('webhook', 'webhook')->middleware('throttle:1200,1,dl-webhook')->name('webhook');
        Route::get('retorno', 'mpReturn')->middleware('throttle:20,1,dl-mp-return')->name('return');
    });

    // ─── Mecânicos da Quebrada (ADR-102): oficinas, mapa, contatos, agendamento pelo site, prévia de link e sitemap ───
    Route::prefix('mecanicos')->name('mecanicos.')->middleware('throttle:180,1,mecanicos')->group(function () {
        Route::controller(MecanicosController::class)->group(function () {
            Route::get('catalogo', 'catalog')->name('catalog');
            Route::get('inicio', 'home')->name('home');
            Route::get('cidades/{slug}', 'city')->where('slug', '[a-z0-9-]+')->name('cities.show');
            Route::get('bairros', 'neighborhoods')->name('neighborhoods');
            Route::get('mapa', 'map')->middleware('throttle:60,1,me-map')->name('map');
            Route::get('oficinas', 'search')->middleware('throttle:90,1,me-workshops-index')->name('workshops.index');
            Route::prefix('oficinas/{slug}')->where(['slug' => '[a-z0-9-]+'])->name('workshops.')->group(function () {
                Route::get('/', 'show')->name('show');
                Route::get('avaliacoes', 'reviews')->name('reviews');
                Route::get('google', 'google')->middleware('throttle:20,1,me-google')->name('google');
                Route::post('toque', 'touch')->middleware('throttle:60,1,me-touch')->name('touch');
                Route::get('ir/{target}', 'go')->whereIn('target', ['whatsapp', 'rota', 'google', 'site', 'instagram', 'facebook', 'youtube'])->middleware('throttle:60,1,me-go')->name('go');
            });
            Route::get('og/oficina/{slug}', 'ogWorkshop')->where('slug', '[a-z0-9-]+')->name('og.workshop');
            Route::get('og/cidade/{slug}', 'ogCity')->where('slug', '[a-z0-9-]+')->name('og.city');
            Route::get('og/especialidade/{slug}', 'ogCategory')->where('slug', '[a-z0-9-]+')->name('og.category');
            Route::get('sitemap.xml', 'sitemap')->name('sitemap');
        });
        Route::controller(MecanicosBookingController::class)->group(function () {
            Route::get('oficinas/{slug}/horarios', 'availability')->where('slug', '[a-z0-9-]+')->middleware('throttle:60,1,me-bookings-availability')->name('bookings.availability');
            Route::post('oficinas/{slug}/agendamentos', 'store')->where('slug', '[a-z0-9-]+')->middleware('throttle:20,60,me-bookings-store')->name('bookings.store');
            Route::prefix('agendamentos/{token}')->where(['token' => '[0-9a-f]{64}'])->name('bookings.')->group(function () {
                Route::get('/', 'track')->middleware('throttle:60,1,me-show')->name('show');
                Route::get('horarios', 'trackAvailability')->middleware('throttle:60,1,me-times')->name('times');
                Route::post('cancelar', 'cancel')->middleware('throttle:10,1,me-cancel')->name('cancel');
                Route::post('remarcar', 'reschedule')->middleware('throttle:10,1,me-reschedule')->name('reschedule');
                Route::delete('dados', 'erase')->middleware('throttle:10,1,me-erase')->name('erase');
            });
        });
    });

    // ─── TV da Quebrada (ADR-103): programação, reprodução, audiência, denúncia, prévia de link e sitemap ───
    // Limites por IP folgados de propósito: nas operadoras de celular, muita gente sai pelo mesmo endereço
    Route::prefix('tv')->name('tv.')->withoutMiddleware('throttle:api')->middleware('throttle:1200,1,tv')->controller(TvController::class)->group(function () {
        Route::get('catalogo', 'catalog')->name('catalog');
        Route::get('inicio', 'home')->name('home');
        Route::get('agora', 'now')->name('now');
        Route::get('canais/{slug}', 'show')->where('slug', '[a-z0-9-]+')->name('channels.show');
        Route::get('programas/{slug}', 'detail')->where('slug', '[a-z0-9-]+')->name('programs.show');
        Route::get('programacao', 'guide')->middleware('throttle:300,1,tv-guide')->name('guide');
        Route::get('busca', 'search')->middleware('throttle:180,1,tv-search')->name('search');
        Route::get('cartoes', 'cards')->middleware('throttle:300,1,tv-cards')->name('cards');
        Route::get('ao-vivo/{id}', 'stream')->whereNumber('id')->name('streams.show');
        Route::post('assistir', 'play')->middleware('throttle:300,1,tv-play')->name('play');
        Route::post('assistir/{token}', 'beat')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:1200,1,tv-beat')->name('beat');
        Route::post('visitas', 'visit')->middleware('throttle:300,1,tv-visit')->name('visit');
        Route::post('denuncias', 'report')->middleware('throttle:6,60,tv-report')->name('reports.store');
        Route::post('envios/aviso', 'uploadNotice')->middleware('throttle:300,1,tv-notice')->name('uploads.notice');
        Route::get('og/programa/{slug}/{episode?}', 'ogProgram')->where(['slug' => '[a-z0-9-]+', 'episode' => '[a-z0-9-]+'])->name('og.program');
        Route::get('og/canal/{slug}', 'ogChannel')->where('slug', '[a-z0-9-]+')->name('og.channel');
        Route::get('sitemap.xml', 'sitemap')->name('sitemap');
    });

    // ─── Botecos da Quebrada (ADR-100): guia público, concurso, certificados, prévia de link e sitemap ───
    Route::prefix('botecos')->name('botecos.')->middleware('throttle:180,1,botecos')->group(function () {
        Route::controller(BotecosController::class)->group(function () {
            Route::get('inicio', 'home')->name('home');
            Route::get('catalogo', 'catalog')->name('catalog');
            Route::get('bairros', 'neighborhoods')->name('neighborhoods');
            Route::get('estabelecimentos', 'search')->name('search');
            Route::get('mapa', 'map')->middleware('throttle:60,1,bt-mapa')->name('map');
            Route::get('cidades/{slug}', 'city')->where('slug', '[a-z0-9-]{1,60}')->name('city');
            Route::post('visitas', 'pageVisit')->middleware('throttle:60,1,bt-visitas')->name('page_visit');
            Route::get('estabelecimentos/{slug}', 'show')->where('slug', '[a-z0-9-]{1,80}')->name('show');
            Route::post('estabelecimentos/{slug}/visita', 'visit')->where('slug', '[a-z0-9-]{1,80}')->middleware('throttle:60,1')->name('visit');
            Route::get('estabelecimentos/{slug}/ir/{target}', 'go')->where(['slug' => '[a-z0-9-]{1,80}', 'target' => 'whatsapp|rota|google|instagram|facebook'])->middleware('throttle:60,1')->name('go');
            Route::get('concurso', 'editions')->name('editions');
            Route::get('concurso/{slug}', 'edition')->where('slug', '[a-z0-9-]{1,80}')->name('editions.show');
            Route::get('certificados/{code}', 'certificate')->where('code', '[A-Za-z]{2}-[A-Za-z0-9]{8}')->middleware('throttle:60,1')->name('certificates.show');
            Route::get('selo/{code}.svg', 'seal')->where('code', '[A-Za-z]{2}-[A-Za-z0-9]{8}')->name('seal');
            Route::get('og/estabelecimento/{slug}', 'ogPlace')->where('slug', '[a-z0-9-]{1,80}')->name('og.place');
            Route::get('og/cidade/{slug}', 'ogCity')->where('slug', '[a-z0-9-]{1,60}')->name('og.city');
            Route::get('og/concurso/{slug}', 'ogEdition')->where('slug', '[a-z0-9-]{1,80}')->name('og.edition');
            Route::get('sitemap.xml', 'sitemap')->name('sitemap');
        });
        Route::get('fichas/{id}/fotos/{n}', [BotecosJurorController::class, 'photo'])->whereNumber(['id', 'n'])->middleware('signed')->name('sheets.photo');
    });

    // ─── Barbeiros da Quebrada (ADR-088): vitrine pública, fila sem login, feed, loja e retornos de terceiros ───
    Route::prefix('barbeiros')->name('barbeiros.')->group(function () {
        Route::controller(BarbeirosController::class)->middleware('throttle:120,1')->group(function () {
            Route::get('inicio', 'home')->name('home');
            Route::get('barbearias', 'search')->name('search');
            Route::get('barbearias/{slug}', 'show')->where('slug', '[a-z0-9-]{2,80}')->name('show');
            Route::get('barbearias/{slug}/horarios', 'availability')->where('slug', '[a-z0-9-]{2,80}')->middleware('throttle:60,1')->name('availability');
            Route::get('barbearias/{slug}/avaliacoes', 'reviews')->where('slug', '[a-z0-9-]{2,80}')->name('reviews');
            Route::get('fila/{token}', 'queueStatus')->where('token', '[A-Za-z0-9]{24}')->name('queue.status');
            Route::post('fila/{token}/sair', 'queueLeave')->where('token', '[A-Za-z0-9]{24}')->middleware('throttle:20,1')->name('queue.leave');
            Route::get('feed', 'feed')->name('feed');
            Route::get('feed/{id}/comentarios', 'comments')->whereNumber('id')->name('feed.comments');
            Route::get('loja', 'store')->name('store');
            Route::get('loja/{id}', 'product')->whereNumber('id')->name('store.product');
        });
        Route::controller(BarbeirosHooksController::class)->group(function () {
            Route::post('mercadopago/webhook', 'webhook')->middleware('throttle:240,1')->name('mp.webhook');
            Route::get('mercadopago/retorno', 'mpReturn')->middleware('throttle:30,1')->name('mp.return');
            Route::get('nuvemshop/retorno', 'nuvemshopReturn')->middleware('throttle:30,1')->name('nuvemshop.return');
        });
    });

    Route::middleware('auth:sanctum')->group(function () {
        // Marceneiros da Quebrada: cliente e criação de vitrine
        Route::prefix('marceneiro')->name('marceneiro.')->controller(MarceneiroMeController::class)->group(function () {
            Route::get('eu', 'me')->name('me');
            Route::get('notificacoes', 'notifications')->name('notifications');
            Route::get('tutoriais', 'tours')->name('tours');
            Route::post('tutoriais', 'saveTours')->middleware('throttle:30,1')->name('tours.save');
            Route::delete('tutoriais', 'resetTours')->name('tours.reset');
            Route::put('notificacoes', 'saveNotifications')->middleware('throttle:10,1')->name('notifications.save');
            Route::post('vitrines', 'createWorkshop')->middleware('throttle:5,60')->name('workshops.store');
            Route::post('convites/{token}', 'acceptInvite')->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:10,1')->name('invites.accept');
            Route::post('profissionais/{slug}/orcamento', 'requestQuote')->where('slug', '[a-z0-9-]+')->middleware('throttle:10,1')->name('quote');
            Route::post('profissionais/{slug}/visitas', 'requestVisit')->where('slug', '[a-z0-9-]+')->middleware('throttle:10,1')->name('visit');
            Route::post('profissionais/{slug}/conversa', 'startConversation')->where('slug', '[a-z0-9-]+')->middleware('throttle:20,1')->name('conversation.start');
            Route::get('meus-pedidos', 'myRequests')->name('requests');
            Route::post('meus-pedidos/{id}/cancelar', 'cancelRequest')->whereNumber('id')->name('requests.cancel');
            Route::get('minhas-visitas', 'myVisits')->name('visits');
            Route::post('minhas-visitas/{id}/cancelar', 'cancelVisit')->whereNumber('id')->name('visits.cancel');
            Route::get('conversas', 'conversations')->name('conversations');
            Route::get('conversas/{id}', 'conversation')->whereNumber('id')->name('conversations.show');
            Route::post('conversas/{id}', 'send')->whereNumber('id')->middleware('throttle:40,1')->name('conversations.send');
            Route::post('pedidos/{id}/avaliar', 'review')->whereNumber('id')->name('orders.review');
        });
        Route::prefix('marceneiro')->name('marceneiro.')->controller(MarceneiroProjectController::class)->group(function () {
            Route::get('meus-projetos', 'myProjects')->name('my-projects');
            Route::get('meus-projetos/{id}', 'myProject')->whereNumber('id')->name('my-projects.show');
        });
        Route::prefix('marceneiro/painel/{workshop}')->whereNumber('workshop')->name('marceneiro.panel.')->controller(MarceneiroProjectController::class)->group(function () {
            Route::get('projetos', 'index')->name('projects');
            Route::post('projetos', 'store')->middleware('throttle:30,1')->name('projects.store');
            Route::get('projetos/{id}', 'show')->whereNumber('id')->name('projects.show');
            Route::put('projetos/{id}', 'update')->whereNumber('id')->name('projects.update');
            Route::post('projetos/{id}/interpretar', 'interpret')->whereNumber('id')->middleware('throttle:20,1')->name('projects.interpret');
            Route::post('projetos/{id}/requisitos', 'addRequirement')->whereNumber('id')->name('projects.requirements.store');
            Route::put('projetos/{id}/requisitos/{rid}', 'setRequirement')->whereNumber('id')->whereNumber('rid')->name('projects.requirements.update');
            Route::post('projetos/{id}/gerar', 'generate')->whereNumber('id')->middleware('throttle:60,1')->name('projects.generate');
            Route::post('projetos/{id}/situacao', 'transition')->whereNumber('id')->name('projects.status');
            Route::post('projetos/{id}/validar', 'validateProject')->whereNumber('id')->name('projects.validate');
            Route::get('projetos/{id}/versoes/{number}', 'version')->whereNumber('id')->whereNumber('number')->name('projects.version');
            Route::get('regras-construtivas', 'rules')->name('rules');
            Route::put('regras-construtivas', 'saveRules')->name('rules.save');
        });
        Route::prefix('marceneiro')->name('marceneiro.')->controller(MarceneiroCommerceController::class)->group(function () {
            Route::get('meus-projetos/{id}/orcamentos', 'myProjectQuotes')->whereNumber('id')->name('my-projects.quotes');
            Route::get('orcamentos/{quoteId}', 'myQuote')->whereNumber('quoteId')->name('quotes.show');
            Route::post('orcamentos/{quoteId}/aceitar', 'acceptQuote')->whereNumber('quoteId')->middleware('throttle:10,1')->name('quotes.accept');
            Route::post('orcamentos/{quoteId}/recusar', 'rejectQuote')->whereNumber('quoteId')->name('quotes.reject');
            Route::get('minhas-compras', 'myOrders')->name('orders');
            Route::get('minhas-compras/{orderId}', 'myOrder')->whereNumber('orderId')->name('orders.show');
            Route::post('minhas-compras/{orderId}/pagar', 'pay')->whereNumber('orderId')->middleware('throttle:10,1')->name('orders.pay');
        });
        Route::prefix('marceneiro')->name('marceneiro.')->controller(MarceneiroDigitalController::class)->group(function () {
            Route::post('projetos-digitais/{slug}/comprar', 'buy')->where('slug', '[a-z0-9-]+')->middleware('throttle:10,1')->name('digital.buy');
            Route::get('meus-projetos-digitais', 'mine')->name('digital.mine');
            Route::get('carteira', 'myWallet')->name('wallet');
            Route::post('carteira/recarga', 'topUpMine')->middleware('throttle:10,1')->name('wallet.topup');
            Route::get('meus-projetos-digitais/{orderId}', 'content')->whereNumber('orderId')->name('digital.content');
            Route::post('meus-projetos-digitais/{orderId}/arquivos/{fileId}/link', 'link')->whereNumber('orderId')->whereUuid('fileId')->middleware('throttle:30,1')->name('digital.link');
        });
        // ERP (ADR-085): suporte da plataforma para a marcenaria
        // ─── TV da Quebrada (ADR-103): Minha TV ───
        Route::prefix('tv/minha-tv')->name('tv.mine.')->middleware('throttle:90,1,tv-mine')->controller(TvAccountController::class)->group(function () {
            Route::get('/', 'show')->name('show');
            Route::put('historico', 'saveHistory')->name('history.save');
            Route::delete('historico/{episode?}', 'clearHistory')->whereNumber('episode')->name('history.clear');
            Route::put('lista/{slug}', 'saveList')->where('slug', '[a-z0-9-]+')->name('list.save');
            Route::delete('lista/{slug}', 'saveList')->where('slug', '[a-z0-9-]+')->name('list.destroy');
        });
        // ─── Delivery Food da Quebrada (ADR-107): conta do cliente, painel da loja e entregador ───
        Route::prefix('delivery')->name('delivery.')->group(function () {
            Route::controller(DeliveryAccountController::class)->name('account.')->group(function () {
                Route::get('minha-conta', 'me')->name('show');
                Route::get('enderecos', 'addresses')->name('addresses');
                Route::post('enderecos', 'saveAddress')->middleware('throttle:30,1,dl-addresses')->name('addresses.store');
                Route::put('enderecos/{id}', 'saveAddress')->whereNumber('id')->name('addresses.update');
                Route::delete('enderecos/{id}', 'deleteAddress')->whereNumber('id')->name('addresses.destroy');
                Route::post('lojas/{slug}/pedidos', 'store')->where('slug', '[a-z0-9-]+')->middleware('throttle:15,1,dl-orders-store')->name('orders.store');
                Route::get('pedidos', 'orders')->name('orders');
                Route::prefix('pedidos/{code}')->where(['code' => 'DF-[A-Z0-9]{8}'])->name('orders.')->group(function () {
                    Route::get('/', 'show')->name('show');
                    Route::post('pagar', 'pay')->middleware('throttle:10,1,dl-pay')->name('pay');
                    Route::post('conferir', 'check')->middleware('throttle:20,1,dl-check')->name('check');
                    Route::post('cancelar', 'cancel')->middleware('throttle:10,1,dl-cancel')->name('cancel');
                    Route::post('reembolso', 'refund')->middleware('throttle:10,1,dl-refund')->name('refund');
                    Route::get('repetir', 'repeat')->name('repeat');
                    Route::post('avaliacao', 'review')->middleware('throttle:10,1,dl-review')->name('review');
                    Route::get('ajuda', 'ticket')->name('tickets');
                    Route::post('ajuda', 'say')->middleware('throttle:20,1,dl-say')->name('tickets.store');
                });
                Route::get('favoritos', 'favorites')->name('favorites');
                Route::put('favoritos', 'favorite')->middleware('throttle:60,1,dl-favorite')->name('favorites.save');
                Route::post('lojas/{slug}/denuncias', 'report')->where('slug', '[a-z0-9-]+')->middleware('throttle:10,60,dl-report')->name('reports.store');
                Route::get('avisos', 'notices')->name('notices');
                Route::post('avisos/lidos', 'readNotices')->name('notices.read');
                Route::post('avisos/aparelho', 'subscribe')->middleware('throttle:20,1,dl-push')->name('push.store');
                Route::delete('avisos/aparelho', 'unsubscribe')->name('push.destroy');
            });
            Route::controller(DeliveryCourierController::class)->prefix('entregador')->name('courier.')->group(function () {
                Route::get('/', 'show')->name('show');
                Route::put('/', 'save')->middleware('throttle:20,1,dl-courier-save')->name('save');
                Route::post('documentos/{kind}', 'doc')->whereIn('kind', ['identity', 'selfie', 'cnh', 'crlv'])->middleware('throttle:20,1,dl-courier-doc')->name('docs.store');
                Route::post('enviar', 'submit')->name('submit');
                Route::post('disponivel', 'online')->middleware('throttle:30,1,dl-courier-online')->name('online');
                Route::post('posicao', 'position')->middleware('throttle:40,1,dl-courier-position')->name('position');
                Route::post('lojas/{id}', 'answerLink')->whereNumber('id')->name('links.answer');
                Route::post('ofertas/{id}', 'answerOffer')->whereNumber('id')->name('offers.answer');
                Route::get('historico', 'history')->name('history');
                Route::post('entregas/{id}/retirar', 'pickup')->whereNumber('id')->name('jobs.pickup');
                Route::post('entregas/{id}/desistir', 'release')->whereNumber('id')->name('jobs.release');
                Route::post('entregas/{id}/concluir', 'finish')->whereNumber('id')->middleware('throttle:15,1,dl-courier-finish')->name('jobs.finish');
                Route::post('recebimentos/{store}', 'confirmPay')->whereNumber('store')->name('pay.confirm');
            });
            Route::post('convites/{id}', [DeliveryPanelController::class, 'answerInvite'])->whereNumber('id')->name('invites.answer');
            Route::prefix('painel')->name('panel.')->group(function () {
                Route::get('/', [DeliveryPanelController::class, 'mine'])->name('mine');
                Route::post('/', [DeliveryPanelController::class, 'create'])->middleware('throttle:10,60,dl-store-create')->name('store');
                Route::prefix('{store}')->whereNumber('store')->group(function () {
                    Route::controller(DeliveryPanelController::class)->group(function () {
                        Route::get('/', 'show')->name('show');
                        Route::patch('/', 'update')->middleware('throttle:60,1,dl-update')->name('update');
                        Route::delete('/', 'destroy')->name('destroy');
                        Route::patch('funcionamento', 'operation')->middleware('throttle:60,1,dl-operation')->name('operation');
                        Route::put('bairros', 'zones')->name('zones');
                        Route::post('enviar', 'submit')->name('submit');
                        Route::post('pausar', 'pause')->name('pause');
                        Route::post('imagem/{which}', 'image')->whereIn('which', ['logo', 'capa'])->middleware('throttle:20,1,dl-image')->name('image');
                        Route::get('cardapio', 'menu')->name('menu');
                        Route::put('cardapio/ordem', 'reorder')->name('menu.reorder');
                        Route::post('secoes', 'saveSection')->name('sections.store');
                        Route::put('secoes/{id}', 'saveSection')->whereNumber('id')->name('sections.update');
                        Route::delete('secoes/{id}', 'deleteSection')->whereNumber('id')->name('sections.destroy');
                        Route::post('produtos', 'saveProduct')->middleware('throttle:60,1,dl-products-store')->name('products.store');
                        Route::put('produtos/{id}', 'saveProduct')->whereNumber('id')->name('products.update');
                        Route::patch('produtos/{id}', 'quickProduct')->whereNumber('id')->name('products.quick');
                        Route::post('produtos/{id}/foto', 'productPhoto')->whereNumber('id')->middleware('throttle:60,1,dl-products-photo')->name('products.photo');
                        Route::post('produtos/{id}/duplicar', 'duplicateProduct')->whereNumber('id')->name('products.duplicate');
                        Route::delete('produtos/{id}', 'deleteProduct')->whereNumber('id')->name('products.destroy');
                        Route::get('promocoes', 'promos')->name('promos');
                        Route::post('promocoes', 'savePromotion')->name('promotions.store');
                        Route::put('promocoes/{id}', 'savePromotion')->whereNumber('id')->name('promotions.update');
                        Route::delete('promocoes/{id}', 'deletePromotion')->whereNumber('id')->name('promotions.destroy');
                        Route::post('cupons', 'saveCoupon')->name('coupons.store');
                        Route::put('cupons/{id}', 'saveCoupon')->whereNumber('id')->name('coupons.update');
                        Route::delete('cupons/{id}', 'deleteCoupon')->whereNumber('id')->name('coupons.destroy');
                        Route::get('pagamentos', 'payments')->name('payments');
                        Route::post('pagamentos/conectar', 'connect')->middleware('throttle:10,1,dl-mp-connect')->name('payments.connect');
                        Route::delete('pagamentos/conta', 'disconnect')->name('payments.disconnect');
                        Route::get('avaliacoes', 'reviews')->name('reviews');
                        Route::put('avaliacoes/{id}/resposta', 'reply')->whereNumber('id')->name('reviews.reply');
                        Route::get('relatorios', 'reports')->middleware('throttle:30,1,dl-reports')->name('reports');
                        Route::get('relatorios/{what}.csv', 'export')->whereIn('what', ['orders', 'products', 'payments'])->middleware('throttle:20,1,dl-export')->name('reports.export');
                        Route::get('equipe', 'team')->name('team');
                        Route::post('equipe', 'invite')->middleware('throttle:20,60,dl-team')->name('team.invite');
                        Route::delete('equipe/{id}', 'removeMember')->whereNumber('id')->name('team.destroy');
                    });
                    Route::controller(DeliveryOrdersController::class)->group(function () {
                        Route::get('pedidos', 'index')->name('orders');
                        Route::prefix('pedidos/{id}')->whereNumber('id')->name('orders.')->group(function () {
                            Route::get('/', 'show')->name('show');
                            Route::post('aceitar', 'accept')->name('accept');
                            Route::post('cancelar', 'cancel')->name('cancel');
                            Route::post('preparar', 'prepare')->name('prepare');
                            Route::post('pronto', 'ready')->name('ready');
                            Route::post('entregador', 'assign')->name('assign');
                            Route::post('entrega-externa', 'external')->name('external');
                            Route::post('rede', 'network')->name('network');
                            Route::post('saiu', 'send')->name('send');
                            Route::post('concluir', 'finish')->middleware('throttle:30,1,dl-orders-finish')->name('finish');
                            Route::post('reembolso', 'refund')->middleware('throttle:20,1,dl-orders-refund')->name('refund');
                        });
                        Route::get('entregadores', 'couriers')->name('couriers');
                        Route::post('entregadores', 'linkCourier')->middleware('throttle:20,1,dl-couriers-link')->name('couriers.store');
                        Route::delete('entregadores/{id}', 'unlinkCourier')->whereNumber('id')->name('couriers.destroy');
                        Route::post('entregadores/{id}/pago', 'payCourier')->whereNumber('id')->name('couriers.paid');
                        Route::get('atendimento', 'tickets')->name('tickets');
                        Route::post('atendimento/{id}', 'answerTicket')->whereNumber('id')->name('tickets.answer');
                    });
                });
            });
        });
        Route::prefix('admin/delivery')->name('admin.delivery.')->group(function () {
            Route::controller(DeliveryAdminController::class)->group(function () {
                Route::get('/', 'overview')->name('overview');
                Route::get('lojas', 'stores')->name('stores');
                Route::post('lojas', 'createStore')->middleware('throttle:30,1,dl-admin-stores')->name('stores.store');
                Route::get('lojas/{id}', 'store')->whereNumber('id')->name('stores.show');
                Route::delete('lojas/{id}', 'deleteStore')->whereNumber('id')->name('stores.destroy');
                Route::post('lojas/{id}/decidir', 'decideStore')->whereNumber('id')->name('stores.decide');
                Route::post('lojas/{id}/licenca', 'license')->whereNumber('id')->name('stores.license');
                Route::post('lojas/{id}/destaque', 'feature')->whereNumber('id')->name('stores.feature');
                Route::get('entregadores', 'couriers')->name('couriers');
                Route::get('entregadores/{id}', 'courier')->whereNumber('id')->name('couriers.show');
                Route::post('entregadores/{id}/decidir', 'decideCourier')->whereNumber('id')->name('couriers.decide');
                Route::get('documentos/{id}', 'courierDoc')->whereNumber('id')->name('couriers.doc');
                Route::get('pedidos', 'orders')->name('orders');
                Route::get('pedidos/{id}', 'order')->whereNumber('id')->name('orders.show');
                Route::post('pedidos/{id}/cancelar', 'cancelOrder')->whereNumber('id')->name('orders.cancel');
                Route::get('atendimento', 'tickets')->name('tickets');
                Route::post('atendimento/{id}', 'answerTicket')->whereNumber('id')->name('tickets.answer');
                Route::get('avaliacoes', 'reviews')->name('reviews');
                Route::post('conteudo/{target}/{id}/ocultar', 'hide')->whereIn('target', ['review', 'product'])->whereNumber('id')->name('content.hide');
                Route::get('denuncias', 'reports')->name('reports');
                Route::post('denuncias/{id}', 'decideReport')->whereNumber('id')->name('reports.decide');
                Route::get('categorias', 'categories')->name('categories');
                Route::post('categorias', 'saveCategory')->name('categories.store');
                Route::put('categorias/ordem', 'orderCategories')->name('categories.order');
                Route::put('categorias/{id}', 'saveCategory')->whereNumber('id')->name('categories.update');
                Route::delete('categorias/{id}', 'deleteCategory')->whereNumber('id')->name('categories.destroy');
                Route::get('cidades', 'cities')->name('cities');
                Route::post('cidades', 'saveCity')->name('cities.store');
                Route::put('cidades/{id}', 'saveCity')->whereNumber('id')->name('cities.update');
                Route::get('usuarios', 'people')->name('people');
                Route::post('administradores', 'addAdmin')->middleware('throttle:30,1,dl-admins')->name('admins.store');
                Route::delete('administradores/{id}', 'removeAdmin')->whereNumber('id')->name('admins.destroy');
                Route::get('auditoria', 'audit')->name('audit');
            });
            Route::controller(DeliveryCommercialController::class)->group(function () {
                Route::get('pagamentos', 'payments')->name('payments');
                Route::post('pagamentos/{id}/conferir', 'recheck')->whereNumber('id')->middleware('throttle:30,1,dl-recheck')->name('payments.recheck');
                Route::get('integracoes', 'integrations')->name('integrations');
                Route::get('comercial', 'commercial')->name('commercial');
                Route::post('comissoes', 'saveRule')->name('rules.store');
                Route::put('comissoes/{id}', 'saveRule')->whereNumber('id')->name('rules.update');
                Route::post('planos', 'savePlan')->name('plans.store');
                Route::put('planos/{id}', 'savePlan')->whereNumber('id')->name('plans.update');
                Route::get('lojas/{store}/acerto', 'ledger')->whereNumber('store')->name('ledger');
                Route::post('lojas/{store}/acerto', 'ledgerAct')->whereNumber('store')->name('ledger.act');
                Route::get('cupons', 'coupons')->name('coupons');
                Route::post('cupons', 'saveCoupon')->name('coupons.store');
                Route::put('cupons/{id}', 'saveCoupon')->whereNumber('id')->name('coupons.update');
                Route::delete('cupons/{id}', 'deleteCoupon')->whereNumber('id')->name('coupons.destroy');
                Route::get('banners', 'banners')->name('banners');
                Route::post('banners', 'saveBanner')->name('banners.store');
                Route::post('banners/{id}', 'saveBanner')->whereNumber('id')->name('banners.update');
                Route::delete('banners/{id}', 'deleteBanner')->whereNumber('id')->name('banners.destroy');
                Route::get('configuracoes', 'settings')->name('settings');
                Route::put('configuracoes', 'saveSettings')->name('settings.update');
                Route::get('relatorios', 'report')->middleware('throttle:30,1,dl-admin-report')->name('report');
                Route::get('relatorios/{what}.csv', 'export')->whereIn('what', ['orders', 'products', 'payments'])->middleware('throttle:20,1,dl-admin-export')->name('report.export');
            });
        });

        // ─── Mecânicos da Quebrada (ADR-102): conta do cliente e painel da oficina ───
        Route::prefix('mecanicos')->name('mecanicos.')->group(function () {
            Route::controller(MecanicosBookingController::class)->name('account.')->group(function () {
                Route::get('minha-conta', 'account')->name('show');
                Route::get('avisos', 'notices')->name('notices');
                Route::post('avisos/lidos', 'readNotices')->name('notices.read');
                Route::post('agendamentos/{token}/guardar', 'attach')->where('token', '[0-9a-f]{64}')->name('bookings.attach');
                Route::put('oficinas/{slug}/minha-avaliacao', 'review')->where('slug', '[a-z0-9-]+')->middleware('throttle:10,1,me-reviews-save')->name('reviews.save');
                Route::delete('oficinas/{slug}/minha-avaliacao', 'deleteReview')->where('slug', '[a-z0-9-]+')->name('reviews.destroy');
                Route::post('oficinas/{slug}/denuncias', 'report')->where('slug', '[a-z0-9-]+')->middleware('throttle:10,60,me-reports-store')->name('reports.store');
            });
            Route::post('convites/{id}', [MecanicosPanelController::class, 'answerInvite'])->whereNumber('id')->name('invites.answer');
            Route::prefix('painel')->name('panel.')->group(function () {
                Route::get('/', [MecanicosPanelController::class, 'mine'])->name('mine');
                Route::post('/', [MecanicosPanelController::class, 'create'])->middleware('throttle:10,60,me-store')->name('store');
                Route::prefix('{workshop}')->whereNumber('workshop')->group(function () {
                    Route::controller(MecanicosPanelController::class)->group(function () {
                        Route::get('/', 'show')->name('show');
                        Route::patch('/', 'update')->middleware('throttle:60,1,me-update')->name('update');
                        Route::delete('/', 'destroy')->name('destroy');
                        Route::post('enviar', 'submit')->name('submit');
                        Route::post('pausar', 'pause')->name('pause');
                        Route::post('logo', 'logo')->middleware('throttle:20,1,me-logo')->name('logo');
                        Route::post('fotos', 'addPhoto')->middleware('throttle:60,1,me-photos-store')->name('photos.store');
                        Route::patch('fotos/{id}', 'updatePhoto')->whereNumber('id')->name('photos.update');
                        Route::post('fotos/{id}/trocar', 'replacePhoto')->whereNumber('id')->middleware('throttle:40,1,me-photos-replace')->name('photos.replace');
                        Route::delete('fotos/{id}', 'deletePhoto')->whereNumber('id')->name('photos.destroy');
                        Route::put('ordem/{what}', 'reorder')->whereIn('what', ['photos', 'videos', 'services'])->name('reorder');
                        Route::post('videos', 'saveVideo')->middleware('throttle:30,1,me-videos-store')->name('videos.store');
                        Route::put('videos/{id}', 'saveVideo')->whereNumber('id')->name('videos.update');
                        Route::delete('videos/{id}', 'deleteVideo')->whereNumber('id')->name('videos.destroy');
                        Route::post('servicos', 'saveService')->middleware('throttle:60,1,me-panel-services-store')->name('services.store');
                        Route::put('servicos/{id}', 'saveService')->whereNumber('id')->name('services.update');
                        Route::post('servicos/{id}/foto', 'servicePhoto')->whereNumber('id')->middleware('throttle:40,1,me-services-photo')->name('services.photo');
                        Route::delete('servicos/{id}', 'deleteService')->whereNumber('id')->name('services.destroy');
                        Route::get('equipe', 'team')->name('team');
                        Route::post('equipe', 'invite')->middleware('throttle:20,60,me-team-invite')->name('team.invite');
                        Route::delete('equipe/{id}', 'removeMember')->whereNumber('id')->name('team.destroy');
                        Route::get('avaliacoes', 'reviews')->name('reviews');
                        Route::put('avaliacoes/{id}/resposta', 'reply')->whereNumber('id')->name('reviews.reply');
                        Route::get('numeros', 'metrics')->name('metrics');
                        Route::get('google', 'google')->name('google');
                        Route::get('google/buscar', 'googleSearch')->middleware('throttle:20,1,me-google-search')->name('google.search');
                        Route::get('google/local', 'googlePlace')->middleware('throttle:20,1,me-google-place')->name('google.place');
                        Route::put('google/local', 'setGooglePlace')->name('google.place.save');
                        Route::post('google/reivindicar', 'claimGoogle')->name('google.claim');
                        Route::post('google/conectar', 'connectGoogle')->middleware('throttle:10,1,me-google-connect')->name('google.connect');
                        Route::post('google/concluir', 'finishGoogle')->middleware('throttle:10,1,me-google-finish')->name('google.finish');
                        Route::get('google/agendas', 'calendars')->middleware('throttle:20,1,me-google-calendars')->name('google.calendars');
                        Route::put('google/agendas', 'chooseCalendar')->middleware('throttle:20,1,me-google-calendars-choose')->name('google.calendars.choose');
                        Route::post('google/verificar', 'verifyGoogle')->middleware('throttle:10,1,me-google-verify')->name('google.verify');
                        Route::delete('google/{purpose}', 'disconnectGoogle')->whereIn('purpose', ['calendar', 'business'])->name('google.disconnect');
                    });
                    Route::controller(MecanicosAgendaController::class)->name('agenda.')->group(function () {
                        Route::put('agenda/regras', 'rules')->name('rules');
                        Route::post('agenda/recursos', 'saveResource')->name('resources.store');
                        Route::put('agenda/recursos/{id}', 'saveResource')->whereNumber('id')->name('resources.update');
                        Route::delete('agenda/recursos/{id}', 'deleteResource')->whereNumber('id')->name('resources.destroy');
                        Route::get('agenda/bloqueios', 'blocks')->name('blocks');
                        Route::post('agenda/bloqueios', 'addBlock')->name('blocks.store');
                        Route::delete('agenda/bloqueios/{id}', 'deleteBlock')->whereNumber('id')->name('blocks.destroy');
                        Route::post('agenda/sincronizar', 'sync')->middleware('throttle:10,1,me-sync')->name('sync');
                        Route::get('agendamentos', 'index')->name('bookings');
                        Route::get('agendamentos/horarios', 'availability')->name('bookings.times');
                        Route::post('agendamentos', 'store')->middleware('throttle:60,1,me-panel-bookings-store')->name('bookings.store');
                        Route::get('agendamentos/{id}', 'show')->whereNumber('id')->name('bookings.show');
                        Route::post('agendamentos/{id}/remarcar', 'reschedule')->whereNumber('id')->name('bookings.reschedule');
                        Route::post('agendamentos/{id}/google', 'resolveConflict')->whereNumber('id')->name('bookings.resolve');
                        Route::post('agendamentos/{id}/{action}', 'act')->whereNumber('id')->whereIn('action', ['confirm', 'refuse', 'start', 'complete', 'cancel', 'no_show'])->name('bookings.act');
                    });
                });
            });
        });
        // ─── Botecos da Quebrada (ADR-100): painel do lojista e painel do jurado ───
        Route::prefix('botecos/painel')->name('botecos.panel.')->controller(BotecosPanelController::class)->group(function () {
            Route::get('/', 'mine')->name('mine');
            Route::post('/', 'create')->middleware('throttle:10,60')->name('store');
            Route::prefix('{place}')->whereNumber('place')->group(function () {
                Route::get('/', 'show')->name('show');
                Route::patch('/', 'update')->middleware('throttle:60,1')->name('update');
                Route::post('enviar', 'submit')->name('submit');
                Route::post('pausar', 'pause')->name('pause');
                Route::post('imagem/{role}', 'image')->whereIn('role', ['logo', 'capa'])->middleware('throttle:20,1')->name('image');
                Route::post('fotos', 'addPhoto')->middleware('throttle:40,1')->name('photos.store');
                Route::delete('fotos/{id}', 'deletePhoto')->whereNumber('id')->name('photos.destroy');
                Route::post('cardapio', 'saveItem')->middleware('throttle:60,1')->name('menu.store');
                Route::put('cardapio/{id}', 'saveItem')->whereNumber('id')->name('menu.update');
                Route::post('cardapio/{id}/foto', 'itemPhoto')->whereNumber('id')->middleware('throttle:40,1')->name('menu.photo');
                Route::delete('cardapio/{id}', 'deleteItem')->whereNumber('id')->name('menu.destroy');
                Route::get('numeros', 'metrics')->name('metrics');
                Route::get('concurso', 'contest')->name('contest');
                Route::post('concurso', 'enter')->middleware('throttle:20,1')->name('contest.enter');
                Route::post('concurso/{id}/foto', 'dishPhoto')->whereNumber('id')->middleware('throttle:20,1')->name('contest.photo');
                Route::post('concurso/{id}/desistir', 'withdraw')->whereNumber('id')->name('contest.withdraw');
            });
        });
        Route::prefix('botecos/jurado')->name('botecos.juror.')->controller(BotecosJurorController::class)->group(function () {
            Route::get('/', 'mine')->name('mine');
            Route::post('convites/{id}/aceitar', 'accept')->whereNumber('id')->name('accept');
            Route::get('{edition}', 'edition')->whereNumber('edition')->name('edition');
            Route::post('{edition}/visitas/{visit}/avaliar', 'evaluate')->whereNumber(['edition', 'visit'])->middleware('throttle:20,1')->name('evaluate');
        });
        // ─── Barbeiros da Quebrada (ADR-088): cliente logado ───
        Route::prefix('barbeiros')->name('barbeiros.')->controller(BarbeirosController::class)->group(function () {
            Route::post('barbearias/{slug}/agendar', 'book')->where('slug', '[a-z0-9-]{2,80}')->middleware('throttle:20,1')->name('book');
            Route::post('barbearias/{slug}/fila', 'joinQueue')->where('slug', '[a-z0-9-]{2,80}')->middleware('throttle:10,1')->name('queue.join');
            Route::post('barbearias/{slug}/seguir', 'follow')->where('slug', '[a-z0-9-]{2,80}')->name('follow');
            Route::delete('barbearias/{slug}/seguir', 'unfollow')->where('slug', '[a-z0-9-]{2,80}')->name('unfollow');
            Route::get('meus-horarios', 'myAppointments')->name('mine');
            Route::post('meus-horarios/{id}/cancelar', 'cancel')->whereNumber('id')->name('cancel');
            Route::post('meus-horarios/{id}/pagar', 'pay')->whereNumber('id')->middleware('throttle:20,1')->name('pay');
            Route::post('meus-horarios/{id}/avaliar', 'review')->whereNumber('id')->name('review');
            Route::get('avisos', 'notices')->name('notices');
            Route::post('avisos/lidos', 'readNotices')->name('notices.read');
            Route::post('feed', 'createPost')->middleware('throttle:15,1')->name('feed.store');
            Route::delete('feed/{id}', 'deletePost')->whereNumber('id')->name('feed.destroy');
            Route::post('feed/{id}/curtir', 'like')->whereNumber('id')->middleware('throttle:120,1')->name('feed.like');
            Route::post('feed/{id}/comentarios', 'comment')->whereNumber('id')->middleware('throttle:30,1')->name('feed.comment');
            Route::delete('comentarios/{id}', 'deleteComment')->whereNumber('id')->name('feed.comment.destroy');
            Route::post('denunciar', 'report')->middleware('throttle:20,1')->name('report');
        });
        // ─── Barbeiros da Quebrada (ADR-088): painel da barbearia ───
        Route::prefix('barbeiros/painel')->name('barbeiros.panel.')->controller(BarbeirosPanelController::class)->group(function () {
            Route::get('/', 'mine')->name('mine');
            Route::post('/', 'create')->middleware('throttle:5,1')->name('store');
            Route::post('convites/{member}/aceitar', 'accept')->whereNumber('member')->name('accept');
            Route::prefix('{shop}')->whereNumber('shop')->group(function () {
                Route::get('/', 'overview')->name('overview');
                Route::patch('/', 'update')->name('update');
                Route::post('publicar', 'publish')->name('publish');
                Route::post('imagem/{role}', 'image')->where('role', 'logo|capa')->middleware('throttle:20,1')->name('image');
                Route::post('fotos', 'addPhoto')->middleware('throttle:30,1')->name('photos.add');
                Route::delete('fotos/{photo}', 'deletePhoto')->whereNumber('photo')->name('photos.destroy');
                Route::get('equipe', 'team')->name('team');
                Route::post('equipe', 'invite')->middleware('throttle:20,1')->name('team.invite');
                Route::patch('equipe/{member}', 'updateMember')->whereNumber('member')->name('team.update');
                Route::post('equipe/{member}/foto', 'memberPhoto')->whereNumber('member')->middleware('throttle:20,1')->name('team.photo');
                Route::get('servicos', 'services')->name('services');
                Route::post('servicos', 'saveService')->name('services.store');
                Route::patch('servicos/{id}', 'saveService')->whereNumber('id')->name('services.update');
                Route::get('produtos', 'products')->name('products');
                Route::post('produtos', 'saveProduct')->name('products.store');
                Route::patch('produtos/{id}', 'saveProduct')->whereNumber('id')->name('products.update');
                Route::get('agenda', 'agenda')->name('agenda');
                Route::get('agenda/horarios', 'staffAvailability')->name('agenda.availability');
                Route::post('agenda', 'staffBook')->name('agenda.book');
                Route::post('agenda/{id}/situacao', 'setStatus')->whereNumber('id')->name('agenda.status');
                Route::post('bloqueios', 'block')->name('blocks.store');
                Route::delete('bloqueios/{id}', 'unblock')->whereNumber('id')->name('blocks.destroy');
                Route::get('fila', 'queueBoard')->name('queue');
                Route::post('fila/abrir', 'queueOpen')->name('queue.open');
                Route::post('fila', 'queueAdd')->name('queue.add');
                Route::post('fila/{id}/{action}', 'queueAct')->whereNumber('id')->where('action', 'call|start|finish|left')->name('queue.act');
                Route::get('caixa', 'cashDay')->name('cash');
                Route::post('caixa/vendas', 'sell')->name('cash.sell');
                Route::post('caixa/vendas/{id}/cancelar', 'cancelSale')->whereNumber('id')->name('cash.cancel');
                Route::post('caixa/fechar', 'closeDay')->name('cash.close');
                Route::get('comissoes', 'commissions')->name('commissions');
                Route::get('clientes', 'clients')->name('clients');
                Route::get('campanhas', 'campaigns')->name('campaigns');
                Route::get('campanhas/publico', 'audiencePreview')->name('campaigns.audience');
                Route::post('campanhas', 'saveCampaign')->name('campaigns.store');
                Route::patch('campanhas/{id}', 'saveCampaign')->whereNumber('id')->name('campaigns.update');
                Route::post('campanhas/{id}/enviar', 'sendCampaign')->whereNumber('id')->middleware('throttle:10,1')->name('campaigns.send');
                Route::get('avaliacoes', 'reviews')->name('reviews');
                Route::post('avaliacoes/{id}/responder', 'reply')->whereNumber('id')->name('reviews.reply');
                Route::get('posts', 'posts')->name('posts');
                Route::post('posts/{post}/desmarcar', 'untag')->whereNumber('post')->name('posts.untag');
                Route::post('pagamentos/ligar', 'connectPayments')->name('payments.connect');
            });
        });
        Route::prefix('marceneiro/painel/{workshop}/suporte')->whereNumber('workshop')->name('marceneiro.support.')->controller(MarceneiroSupportController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->middleware('throttle:10,1')->name('store');
            Route::get('{id}', 'show')->whereNumber('id')->name('show');
            Route::post('{id}', 'reply')->whereNumber('id')->middleware('throttle:30,1')->name('reply');
        });
        // ERP Fase 8 (ADR-084): comentários internos da equipe em projetos, pedidos e ordens de produção
        Route::prefix('marceneiro/painel/{workshop}/comentarios')->whereNumber('workshop')->name('marceneiro.comments.')->controller(MarceneiroCommentController::class)->group(function () {
            Route::get('{type}/{id}', 'index')->whereIn('type', ['project', 'order', 'production_order'])->whereNumber('id')->name('index');
            Route::post('{type}/{id}', 'store')->whereIn('type', ['project', 'order', 'production_order'])->whereNumber('id')->middleware('throttle:60,1')->name('store');
            Route::delete('{comment}', 'destroy')->whereNumber('comment')->name('destroy');
        });
        // ERP Fase 7B (ADR-083): relatórios gerenciais (tela, CSV, Excel; PDF pela página de impressão)
        Route::prefix('marceneiro/painel/{workshop}/relatorios-erp')->whereNumber('workshop')->name('marceneiro.reports.')->controller(MarceneiroReportController::class)->group(function () {
            Route::get('/', 'catalog')->name('catalog');
            Route::get('{key}', 'show')->where('key', '[a-z_]{2,30}')->middleware('throttle:60,1,mc-reports')->name('show');
        });
        // ERP Fase 7A (ADR-082): assistente com ferramentas fechadas, avisos automáticos e caixa de entrada
        Route::prefix('marceneiro')->name('marceneiro.assistant.')->controller(MarceneiroAssistantController::class)->group(function () {
            Route::get('painel/{workshop}/assistente', 'meta')->whereNumber('workshop')->name('meta');
            Route::post('painel/{workshop}/assistente', 'ask')->whereNumber('workshop')->middleware('throttle:30,1,mc-assistant')->name('ask');
            Route::get('painel/{workshop}/automacoes', 'automations')->whereNumber('workshop')->name('automations');
            Route::put('painel/{workshop}/automacoes', 'saveAutomations')->whereNumber('workshop')->name('automations.save');
            Route::get('avisos', 'inbox')->name('inbox');
            Route::post('avisos/lidos', 'markRead')->name('inbox.read');
        });
        // ERP Fase 6B (ADR-081): pessoas (colaboradores, horas, produtividade, bonificações, despesas, documentos, treinamentos, folha) e portal do cliente
        Route::prefix('marceneiro/painel/{workshop}/pessoas')->whereNumber('workshop')->name('marceneiro.people.')->controller(MarceneiroPeopleController::class)->group(function () {
            Route::get('meta', 'meta')->name('meta');
            Route::get('/', 'list')->name('index');
            Route::post('/', 'save')->name('store');
            Route::post('importar-equipe', 'import')->name('import');
            Route::get('horas', 'entries')->name('entries');
            Route::post('horas', 'logTime')->middleware('throttle:60,1')->name('entries.store');
            Route::post('horas/decisao', 'decide')->name('entries.decide');
            Route::delete('horas/{id}', 'deleteEntry')->whereNumber('id')->name('entries.destroy');
            Route::get('produtividade', 'productivity')->name('productivity');
            Route::get('despesas', 'claims')->name('claims');
            Route::post('despesas', 'submitClaim')->middleware('throttle:30,1')->name('claims.store');
            Route::post('despesas/{id}/decisao', 'decideClaim')->whereNumber('id')->name('claims.decide');
            Route::post('despesas/{id}/lancar', 'postClaim')->whereNumber('id')->name('claims.post');
            Route::get('despesas/{id}/comprovante', 'claimReceipt')->whereNumber('id')->name('claims.receipt');
            Route::post('bonificacoes/{bonus}/lancar', 'postBonus')->whereNumber('bonus')->name('bonuses.post');
            Route::post('bonificacoes/{bonus}/cancelar', 'cancelBonus')->whereNumber('bonus')->name('bonuses.cancel');
            Route::get('documentos/{doc}', 'document')->whereNumber('doc')->name('documents.show');
            Route::delete('documentos/{doc}', 'deleteDocument')->whereNumber('doc')->name('documents.destroy');
            Route::delete('treinamentos/{training}', 'deleteTraining')->whereNumber('training')->name('trainings.destroy');
            Route::get('folha', 'payroll')->name('payroll');
            Route::get('{id}', 'show')->whereNumber('id')->name('show');
            Route::put('{id}', 'save')->whereNumber('id')->name('update');
            Route::post('{id}/bonificacoes', 'addBonus')->whereNumber('id')->name('bonuses.store');
            Route::post('{id}/documentos', 'addDocument')->whereNumber('id')->middleware('throttle:30,1')->name('documents.store');
            Route::post('{id}/treinamentos', 'addTraining')->whereNumber('id')->name('trainings.store');
        });
        Route::prefix('marceneiro')->name('marceneiro.portal.')->controller(MarceneiroPeopleController::class)->group(function () {
            Route::get('meu-portal', 'portal')->name('overview');
            Route::get('minhas-compras/{orderId}/manual', 'manual')->whereNumber('orderId')->name('manual');
            Route::get('meus-contratos/{contractId}', 'contract')->whereNumber('contractId')->name('contract');
            Route::post('meus-contratos/{contractId}/aceite', 'signContract')->whereNumber('contractId')->middleware('throttle:10,1')->name('contract.sign');
        });
        // ERP Fase 6A (ADR-080): entregas, montagens, app do montador e assistência técnica
        Route::prefix('marceneiro/painel/{workshop}')->whereNumber('workshop')->name('marceneiro.logistics.')->controller(MarceneiroLogisticsController::class)->group(function () {
            Route::get('entregas/meta', 'meta')->name('meta');
            Route::post('entregas/veiculos', 'saveVehicle')->name('vehicles.store');
            Route::put('entregas/veiculos/{id}', 'saveVehicle')->whereNumber('id')->name('vehicles.update');
            Route::post('entregas/equipes', 'saveCrew')->name('crews.store');
            Route::put('entregas/equipes/{id}', 'saveCrew')->whereNumber('id')->name('crews.update');
            Route::get('entregas', 'list')->name('index');
            Route::post('entregas', 'schedule')->name('store');
            Route::get('entregas/roteiro', 'route')->name('route');
            Route::post('entregas/roteiro', 'route')->name('route.apply');
            Route::put('entregas/{id}', 'update')->whereNumber('id')->name('update');
            Route::get('entregas/{id}', 'job')->whereNumber('id')->name('job');
            Route::post('entregas/{id}/volumes', 'volume')->whereNumber('id')->name('volumes');
            Route::post('entregas/{id}/volumes/ler', 'scanVolume')->whereNumber('id')->middleware('throttle:240,1')->name('volumes.scan');
            Route::put('entregas/{id}/checklist', 'checklist')->whereNumber('id')->name('checklist');
            Route::post('entregas/{id}/ocorrencias', 'occurrence')->whereNumber('id')->name('occurrences');
            Route::post('entregas/ocorrencias/{occ}/resolver', 'resolveOccurrence')->whereNumber('occ')->name('occurrences.resolve');
            Route::post('entregas/{id}/fotos', 'photo')->whereNumber('id')->middleware('throttle:60,1')->name('photos');
            Route::get('entregas/fotos/{photo}', 'photoFile')->whereNumber('photo')->name('photos.file');
            Route::post('entregas/{id}/{action}', 'act')->whereNumber('id')->whereIn('action', ['load', 'depart', 'arrive', 'complete', 'fail', 'cancel'])->name('act');
            Route::get('assistencia', 'tickets')->name('tickets');
            Route::post('assistencia', 'openTicket')->name('tickets.store');
            Route::get('assistencia/{id}', 'ticket')->whereNumber('id')->name('tickets.show');
            Route::get('assistencia/{id}/especificacao', 'specs')->whereNumber('id')->name('tickets.specs');
            Route::put('assistencia/{id}', 'updateTicket')->whereNumber('id')->name('tickets.update');
            Route::put('assistencia/{id}/custos', 'ticketCosts')->whereNumber('id')->name('tickets.costs');
            Route::post('assistencia/{id}/cobrar', 'charge')->whereNumber('id')->name('tickets.charge');
            Route::post('assistencia/{id}/reposicao', 'spareParts')->whereNumber('id')->name('tickets.spare');
            Route::post('assistencia/{id}/visita', 'ticketVisit')->whereNumber('id')->name('tickets.visit');
            Route::post('assistencia/{id}/fotos', 'ticketPhoto')->whereNumber('id')->middleware('throttle:60,1')->name('tickets.photos');
        });
        Route::prefix('marceneiro')->name('marceneiro.service.')->controller(MarceneiroLogisticsController::class)->group(function () {
            Route::get('minhas-compras/{orderId}/assistencia', 'myTickets')->whereNumber('orderId')->name('mine');
            Route::post('minhas-compras/{orderId}/assistencia', 'myOpen')->whereNumber('orderId')->middleware('throttle:10,1')->name('mine.store');
            Route::post('assistencia/{ticketId}', 'myAct')->whereNumber('ticketId')->middleware('throttle:20,1')->name('mine.act');
            Route::post('assistencia/{ticketId}/fotos', 'myPhoto')->whereNumber('ticketId')->middleware('throttle:20,1')->name('mine.photos');
            Route::get('assistencia/{ticketId}/fotos/{photo}', 'myPhotoFile')->whereNumber('ticketId')->whereNumber('photo')->name('mine.photos.file');
        });
        // ERP Fase 5B (ADR-079): propostas, contratos e fiscal (preparado e desligado)
        Route::prefix('marceneiro/painel/{workshop}')->whereNumber('workshop')->name('marceneiro.proposals.')->controller(MarceneiroProposalController::class)->group(function () {
            Route::get('propostas', 'list')->name('index');
            Route::get('propostas/{id}', 'show')->whereNumber('id')->name('show');
            Route::put('propostas/{id}/condicoes', 'terms')->whereNumber('id')->name('terms');
            Route::post('propostas/{id}/link', 'link')->whereNumber('id')->name('link');
            Route::post('propostas/links/{link}/revogar', 'revokeLink')->whereNumber('link')->name('link.revoke');
            Route::post('propostas/{id}/converter/{what}', 'convert')->whereNumber('id')->where('what', 'aceite-presencial|ordem-de-producao|reserva|compras|contas-a-receber')->name('convert');
            Route::get('contratos/modelos', 'templates')->name('templates');
            Route::post('contratos/modelos', 'saveTemplate')->name('templates.store');
            Route::put('contratos/modelos/{id}', 'saveTemplate')->whereNumber('id')->name('templates.update');
            Route::post('contratos/modelos/{id}/revisado', 'reviewTemplate')->whereNumber('id')->name('templates.review');
            Route::get('contratos', 'contracts')->name('contracts');
            Route::post('contratos', 'generateContract')->name('contracts.store');
            Route::put('contratos/{id}', 'updateContract')->whereNumber('id')->name('contracts.update');
            Route::post('contratos/{id}/enviar', 'sendContract')->whereNumber('id')->name('contracts.send');
            Route::post('contratos/{id}/cancelar', 'cancelContract')->whereNumber('id')->name('contracts.cancel');
            Route::get('fiscal', 'fiscal')->name('fiscal');
            Route::put('fiscal/configuracoes', 'fiscalSettings')->name('fiscal.settings');
            Route::post('fiscal/certificado', 'certificate')->middleware('throttle:10,1')->name('fiscal.certificate');
            Route::post('fiscal/regras', 'saveRule')->name('fiscal.rules.store');
            Route::post('fiscal/regras/{id}', 'saveRule')->whereNumber('id')->name('fiscal.rules.version');
            Route::post('fiscal/pre-notas', 'prepare')->name('fiscal.prepare');
            Route::post('fiscal/pre-notas/{id}/emitir', 'emit')->whereNumber('id')->name('fiscal.emit');
        });
        // ERP Fase 5A (ADR-078): financeiro, conciliação e custeio por projeto
        Route::prefix('marceneiro/painel/{workshop}/financeiro-erp')->whereNumber('workshop')->name('marceneiro.fin.')->controller(MarceneiroFinanceController::class)->group(function () {
            Route::get('cadastros', 'catalogs')->name('catalogs');
            Route::post('plano-de-contas', 'saveChart')->name('chart.store');
            Route::put('plano-de-contas/{id}', 'saveChart')->whereNumber('id')->name('chart.update');
            Route::post('centros-de-custo', 'saveCenter')->name('centers.store');
            Route::put('centros-de-custo/{id}', 'saveCenter')->whereNumber('id')->name('centers.update');
            Route::post('contas', 'saveAccount')->name('accounts.store');
            Route::put('contas/{id}', 'saveAccount')->whereNumber('id')->name('accounts.update');
            Route::get('contas/{id}/extrato', 'statement')->whereNumber('id')->name('accounts.statement');
            Route::get('contas/{id}/importacoes', 'statements')->whereNumber('id')->name('accounts.imports');
            Route::get('contas/{id}/conciliacao', 'lines')->whereNumber('id')->name('accounts.lines');
            Route::post('conciliacao/importar', 'import')->middleware('throttle:20,1')->name('import');
            Route::post('conciliacao/linhas/{id}', 'reconcile')->whereNumber('id')->name('reconcile');
            Route::post('transferencias', 'transfer')->name('transfer');
            Route::get('titulos', 'list')->name('index');
            Route::post('titulos', 'create')->name('store');
            Route::put('titulos/{id}', 'update')->whereNumber('id')->name('update');
            Route::post('titulos/{id}/baixar', 'settle')->whereNumber('id')->name('settle');
            Route::post('titulos/{id}/estornar', 'reverse')->whereNumber('id')->name('reverse');
            Route::post('titulos/{id}/cancelar', 'cancel')->whereNumber('id')->name('cancel');
            Route::post('recorrencias', 'saveRecurrence')->name('recurrences.store');
            Route::put('recorrencias/{id}', 'saveRecurrence')->whereNumber('id')->name('recurrences.update');
            Route::post('renegociacoes', 'renegotiate')->name('renegotiate');
            Route::get('inadimplencia', 'delinquency')->name('delinquency');
            Route::get('fluxo', 'cashflow')->name('cashflow');
            Route::get('dre', 'dre')->name('dre');
            Route::get('comissoes', 'commissions')->name('commissions');
            Route::post('comissoes', 'payCommissions')->name('commissions.pay');
            Route::get('custeio/projetos/{project}', 'costing')->whereNumber('project')->name('costing');
            Route::get('custeio/rentabilidade', 'profitability')->name('profitability');
            Route::put('custeio/configuracoes', 'costingSettings')->name('costing.settings');
        });
        // ERP Fase 4 (ADR-077): PCP, rastreio por peça, qualidade, máquinas e MRP
        Route::prefix('marceneiro/painel/{workshop}/pcp')->whereNumber('workshop')->name('marceneiro.pcp.')->controller(MarceneiroPcpController::class)->group(function () {
            Route::get('config', 'meta')->name('meta');
            Route::put('config/calendario', 'saveSettings')->name('settings');
            Route::post('config/etapas', 'saveType')->name('types.store');
            Route::put('config/etapas/{id}', 'saveType')->whereNumber('id')->name('types.update');
            Route::get('ordens', 'orders')->name('orders');
            Route::get('ordens/{id}', 'order')->whereNumber('id')->name('orders.show');
            Route::put('ordens/{id}', 'updateOrder')->whereNumber('id')->name('orders.update');
            Route::post('ordens/{id}/gerar-etapas', 'generate')->whereNumber('id')->name('orders.generate');
            Route::post('ordens/{id}/liberar', 'release')->whereNumber('id')->name('orders.release');
            Route::post('ordens/{id}/etapas', 'addOperation')->whereNumber('id')->name('orders.add_op');
            Route::get('ordens/{id}/pecas', 'pieces')->whereNumber('id')->name('orders.pieces');
            Route::post('ordens/{id}/pecas/gerar', 'generatePieces')->whereNumber('id')->name('orders.pieces.generate');
            Route::get('etapas', 'operations')->name('ops');
            Route::put('etapas/{id}', 'updateOperation')->whereNumber('id')->name('ops.update');
            Route::put('etapas/{id}/checklist', 'checklist')->whereNumber('id')->name('ops.checklist');
            Route::post('etapas/{id}/fotos', 'addPhoto')->whereNumber('id')->middleware('throttle:30,1')->name('ops.photo');
            Route::post('etapas/{id}/{action}', 'act')->whereNumber('id')->where('action', 'iniciar|pausar|retomar|concluir|reabrir|dispensar')->name('ops.act');
            Route::get('fotos/{id}', 'photo')->whereNumber('id')->name('photo');
            Route::post('programar', 'schedule')->name('schedule');
            Route::get('capacidade', 'capacity')->name('capacity');
            Route::post('rastreio/ler', 'scan')->middleware('throttle:240,1')->name('scan');
            Route::get('rastreio/{code}', 'history')->where('code', '[A-Za-z0-9:-]+')->name('trace');
        });
        Route::prefix('marceneiro/painel/{workshop}/qualidade')->whereNumber('workshop')->name('marceneiro.quality.')->controller(MarceneiroQualityController::class)->group(function () {
            Route::get('checklists', 'checklists')->name('checklists');
            Route::put('checklists/{id}', 'saveChecklist')->whereNumber('id')->name('checklists.update');
            Route::post('ordens/{po}/inspecoes', 'inspect')->whereNumber('po')->name('inspect');
            Route::get('nao-conformidades', 'list')->name('ncs');
            Route::post('nao-conformidades', 'create')->name('ncs.store');
            Route::put('nao-conformidades/{id}', 'update')->whereNumber('id')->name('ncs.update');
            Route::post('nao-conformidades/{id}/retrabalho', 'rework')->whereNumber('id')->name('ncs.rework');
            Route::post('nao-conformidades/{id}/encerrar', 'close')->whereNumber('id')->name('ncs.close');
            Route::post('nao-conformidades/{id}/fotos', 'addPhoto')->whereNumber('id')->middleware('throttle:30,1')->name('ncs.photo');
            Route::get('relatorio', 'report')->name('report');
        });
        Route::prefix('marceneiro/painel/{workshop}')->whereNumber('workshop')->name('marceneiro.machines.')->controller(MarceneiroMachineController::class)->group(function () {
            Route::get('maquinas', 'list')->name('index');
            Route::post('maquinas', 'save')->name('store');
            Route::put('maquinas/{id}', 'save')->whereNumber('id')->name('update');
            Route::get('maquinas/{id}/historico', 'usage')->whereNumber('id')->name('usage');
            Route::get('manutencoes', 'maintenances')->name('maintenances');
            Route::post('manutencoes', 'addMaintenance')->name('maintenances.store');
            Route::post('manutencoes/{id}/concluir', 'finishMaintenance')->whereNumber('id')->name('maintenances.finish');
            Route::get('mrp', 'mrp')->name('mrp');
            Route::post('mrp/compras', 'mrpPurchase')->name('mrp.purchase');
            Route::post('mrp/reservas', 'mrpReserve')->name('mrp.reserve');
        });
        // ERP Fase 3 (ADR-076): chapas, sobras, inventário e compras
        Route::prefix('marceneiro/painel/{workshop}/estoque-erp')->whereNumber('workshop')->name('marceneiro.stock.')->controller(MarceneiroStockController::class)->group(function () {
            Route::get('chapas', 'sheets')->name('sheets');
            Route::post('chapas', 'createSheets')->name('sheets.store');
            Route::post('chapas/reservar', 'reserve')->name('sheets.reserve');
            Route::post('chapas/{id}/liberar', 'release')->whereNumber('id')->name('sheets.release');
            Route::post('chapas/{id}/situacao', 'sheetStatus')->whereNumber('id')->name('sheets.status');
            Route::get('historico/{type}/{id}', 'history')->where('type', 'chapa|sobra')->whereNumber('id')->name('history');
            Route::post('transferir', 'transfer')->name('transfer');
            Route::post('projetos/{project}/corte-concluido', 'finishCutting')->whereNumber('project')->name('finish_cutting');
            Route::get('sobras', 'offcuts')->name('offcuts');
            Route::put('sobras/{id}', 'updateOffcut')->whereNumber('id')->name('offcuts.update');
            Route::post('sobras/{id}/descartar', 'discardOffcut')->whereNumber('id')->name('offcuts.discard');
            Route::get('inventarios', 'counts')->name('counts');
            Route::post('inventarios', 'openCount')->name('counts.store');
            Route::get('inventarios/{id}', 'count')->whereNumber('id')->name('counts.show');
            Route::put('inventarios/{id}', 'setCounts')->whereNumber('id')->name('counts.update');
            Route::post('inventarios/{id}/fechar', 'closeCount')->whereNumber('id')->name('counts.close');
        });
        Route::prefix('marceneiro/painel/{workshop}/compras')->whereNumber('workshop')->name('marceneiro.purchasing.')->controller(MarceneiroPurchasingController::class)->group(function () {
            Route::get('fornecedores', 'vendors')->name('vendors');
            Route::post('fornecedores', 'saveVendor')->name('vendors.store');
            Route::put('fornecedores/{id}', 'saveVendor')->whereNumber('id')->name('vendors.update');
            Route::get('precos', 'prices')->name('prices');
            Route::get('pedidos', 'orders')->name('orders');
            Route::post('pedidos', 'saveOrder')->name('orders.store');
            Route::get('pedidos/{id}', 'order')->whereNumber('id')->name('orders.show');
            Route::put('pedidos/{id}', 'saveOrder')->whereNumber('id')->name('orders.update');
            Route::post('pedidos/{id}/{action}', 'orderAction')->whereNumber('id')->where('action', 'enviar-aprovacao|aprovar|recusar|enviado|cancelar')->name('orders.action');
            Route::post('nfe', 'nfePreview')->middleware('throttle:30,1')->name('nfe');
            Route::get('recebimentos', 'receipts')->name('receipts');
            Route::post('recebimentos', 'receive')->name('receipts.store');
            Route::post('recebimentos/{id}/devolver', 'returnToVendor')->whereNumber('id')->name('receipts.return');
            Route::get('sugestoes', 'suggestions')->name('suggestions');
            Route::post('sugestoes/pedidos', 'ordersFromSuggestions')->name('suggestions.orders');
        });
        // ERP Fase 2B (ADR-075): CRM
        Route::prefix('marceneiro/painel/{workshop}/crm')->whereNumber('workshop')->name('marceneiro.crm.')->controller(MarceneiroCrmController::class)->group(function () {
            Route::get('funis', 'pipelines')->name('pipelines');
            Route::post('funis', 'savePipeline')->name('pipelines.store');
            Route::put('funis/{id}', 'savePipeline')->whereNumber('id')->name('pipelines.update');
            Route::get('funis/{pipeline}/quadro', 'board')->whereNumber('pipeline')->name('board');
            Route::post('negocios', 'saveDeal')->name('deals.store');
            Route::put('negocios/{id}', 'saveDeal')->whereNumber('id')->name('deals.update');
            Route::post('negocios/{id}/mover', 'moveDeal')->whereNumber('id')->name('deals.move');
            Route::post('importar-pedidos', 'importLeads')->middleware('throttle:10,1')->name('import');
            Route::get('atividades', 'activities')->name('activities');
            Route::post('atividades', 'addActivity')->name('activities.store');
            Route::post('atividades/{id}/feita', 'doneActivity')->whereNumber('id')->name('activities.done');
            Route::get('clientes/{id}', 'customer')->whereNumber('id')->name('customers.show');
        });
        // ERP/PDV Fase 2A (ADR-074): PDV, produtos, tabelas de preço e caixa
        Route::prefix('marceneiro/painel/{workshop}/pdv')->whereNumber('workshop')->name('marceneiro.pos.')->controller(MarceneiroPosController::class)->group(function () {
            Route::get('catalogo', 'snapshot')->name('snapshot');
            Route::get('codigo', 'lookup')->middleware('throttle:240,1')->name('lookup');
            Route::get('clientes', 'customers')->middleware('throttle:120,1')->name('customers');
            Route::post('clientes', 'quickCustomer')->middleware('throttle:30,1')->name('customers.store');
            Route::get('vendas', 'sales')->name('sales');
            Route::post('vendas', 'complete')->middleware('throttle:120,1')->name('sales.store');
            Route::post('vendas/suspender', 'suspend')->middleware('throttle:60,1')->name('sales.suspend');
            Route::post('sincronizar', 'sync')->middleware('throttle:30,1')->name('sync');
            Route::get('vendas/{id}', 'sale')->whereNumber('id')->name('sales.show');
            Route::post('vendas/{id}/cancelar', 'cancel')->whereNumber('id')->name('sales.cancel');
            Route::delete('vendas/{id}', 'discard')->whereNumber('id')->name('sales.discard');
            Route::get('cortes', 'cuts')->name('cuts');
            Route::post('cortes/{id}/feito', 'cutDone')->whereNumber('id')->name('cuts.done');
            Route::get('produtos', 'products')->name('products');
            Route::post('produtos', 'saveProduct')->name('products.store');
            Route::put('produtos/{id}', 'saveProduct')->whereNumber('id')->name('products.update');
            Route::post('produtos/importar', 'importProducts')->middleware('throttle:10,1')->name('products.import');
            Route::post('tabelas', 'saveTable')->name('tables.store');
            Route::put('tabelas/{id}', 'saveTable')->whereNumber('id')->name('tables.update');
            Route::put('tabelas/{id}/precos', 'tablePrices')->whereNumber('id')->name('tables.prices');
            Route::put('configuracoes', 'settings')->name('settings');
            Route::get('caixas', 'registers')->name('registers');
            Route::post('caixas', 'saveRegister')->name('registers.store');
            Route::put('caixas/{id}', 'saveRegister')->whereNumber('id')->name('registers.update');
            Route::post('caixas/{id}/abrir', 'openRegister')->whereNumber('id')->name('registers.open');
            Route::get('turnos', 'sessions')->name('sessions');
            Route::get('turnos/{id}', 'session')->whereNumber('id')->name('sessions.show');
            Route::post('turnos/{id}/movimento', 'movement')->whereNumber('id')->name('sessions.movement');
            Route::post('turnos/{id}/fechar', 'closeSession')->whereNumber('id')->name('sessions.close');
            // Fase 2B (ADR-075)
            Route::post('cobrancas', 'createCharge')->middleware('throttle:30,1')->name('charges.store');
            Route::get('cobrancas/pendentes', 'orphanCharges')->name('charges.orphans');
            Route::get('cobrancas/{id}', 'charge')->whereNumber('id')->middleware('throttle:120,1')->name('charges.show');
            Route::post('cobrancas/{id}/cancelar', 'cancelCharge')->whereNumber('id')->name('charges.cancel');
            Route::get('maquininhas', 'terminals')->name('terminals');
            Route::post('maquininhas/modo-pdv', 'terminalPdvMode')->name('terminals.pdv');
            Route::post('vendas/{id}/devolver', 'returnItems')->whereNumber('id')->name('sales.return');
            Route::post('vendas/{id}/email', 'emailReceipt')->whereNumber('id')->middleware('throttle:20,1')->name('sales.email');
            Route::get('clientes/{id}/credito', 'customerCredit')->whereNumber('id')->name('customers.credit');
            Route::get('vales/{code}', 'voucher')->where('code', '[A-Za-z0-9]{4,16}')->middleware('throttle:60,1')->name('vouchers.show');
        });
        // ERP/PDV Fase 1 (ADR-073)
        Route::prefix('marceneiro/painel/{workshop}/erp')->whereNumber('workshop')->name('marceneiro.erp.')->controller(MarceneiroErpController::class)->group(function () {
            Route::get('meta', 'meta')->name('meta');
            Route::get('indicadores', 'dashboard')->middleware('throttle:60,1')->name('dashboard');
            Route::get('filiais', 'branches')->name('branches');
            Route::post('filiais', 'saveBranch')->name('branches.store');
            Route::put('filiais/{id}', 'saveBranch')->whereNumber('id')->name('branches.update');
            Route::post('depositos', 'saveWarehouse')->name('warehouses.store');
            Route::put('depositos/{id}', 'saveWarehouse')->whereNumber('id')->name('warehouses.update');
            Route::get('perfis', 'profiles')->name('profiles');
            Route::post('perfis', 'saveProfile')->name('profiles.store');
            Route::put('perfis/{id}', 'saveProfile')->whereNumber('id')->name('profiles.update');
            Route::delete('perfis/{id}', 'deleteProfile')->whereNumber('id')->name('profiles.destroy');
            Route::put('equipe/{memberId}/acesso', 'memberAccess')->whereNumber('memberId')->name('members.access');
        });
        Route::prefix('marceneiro/fornecedor')->name('marceneiro.supplier.')->controller(MarceneiroSupplyController::class)->group(function () {
            Route::get('/', 'me')->name('me');
            Route::put('/', 'save')->middleware('throttle:10,1')->name('save');
            Route::get('cotacoes', 'open')->name('rfqs');
            Route::get('cotacoes/{id}', 'showForSupplier')->whereNumber('id')->name('rfqs.show');
            Route::post('cotacoes/{id}/resposta', 'respond')->whereNumber('id')->middleware('throttle:30,1')->name('rfqs.respond');
            Route::delete('cotacoes/{id}/resposta', 'withdraw')->whereNumber('id')->name('rfqs.withdraw');
        });
        Route::prefix('marceneiro/painel/{workshop}')->whereNumber('workshop')->name('marceneiro.panel.')->group(function () {
            Route::controller(MarceneiroSupplyController::class)->group(function () {
                Route::get('fornecedores', 'directory')->name('suppliers');
                Route::get('cotacoes', 'index')->name('rfqs');
                Route::post('cotacoes', 'store')->middleware('throttle:20,1')->name('rfqs.store');
                Route::get('cotacoes/{id}', 'show')->whereNumber('id')->name('rfqs.show');
                Route::post('cotacoes/{id}/escolher', 'accept')->whereNumber('id')->name('rfqs.accept');
                Route::post('cotacoes/{id}/receber', 'receive')->whereNumber('id')->name('rfqs.receive');
                Route::post('cotacoes/{id}/cancelar', 'cancel')->whereNumber('id')->name('rfqs.cancel');
            });
            Route::controller(MarceneiroDigitalController::class)->group(function () {
                Route::get('projetos-digitais', 'panelIndex')->name('digital');
                Route::post('projetos-digitais', 'panelStore')->name('digital.store');
                Route::put('projetos-digitais/{id}', 'panelUpdate')->whereNumber('id')->name('digital.update');
                Route::post('projetos-digitais/{id}/arquivos', 'panelFile')->whereNumber('id')->middleware('throttle:30,1')->name('digital.files');
                Route::delete('projetos-digitais/{id}/arquivos/{fileId}', 'panelFileDelete')->whereNumber('id')->whereUuid('fileId')->name('digital.files.destroy');
                Route::post('projetos-digitais/{id}/capa', 'panelCover')->whereNumber('id')->name('digital.cover');
                Route::post('projetos-digitais/{id}/publicar', 'panelPublish')->whereNumber('id')->name('digital.publish');
                Route::get('plano', 'plan')->name('plan');
                Route::post('plano/pedido', 'requestPlan')->middleware('throttle:10,1')->name('plan.request');
                Route::get('consumo', 'usage')->name('usage');
                Route::post('carteira/recarga', 'topUpWorkshop')->middleware('throttle:10,1')->name('wallet.topup');
                Route::post('plano/pagar', 'payPlan')->middleware('throttle:10,1')->name('plan.pay');
            });
        });
        Route::prefix('marceneiro')->name('marceneiro.')->controller(MarceneiroOpsController::class)->group(function () {
            Route::post('minhas-compras/{orderId}/montagem', 'scheduleAssembly')->whereNumber('orderId')->middleware('throttle:10,1')->name('orders.assembly');
            Route::post('conversas/{id}/anexo', 'customerAttach')->whereNumber('id')->middleware('throttle:20,1')->name('conversations.attach');
            Route::get('conversas/{id}/anexos/{mid}', 'customerFile')->whereNumber('id')->whereNumber('mid')->name('conversations.file');
            Route::post('conversas/{id}/aprovacoes/{mid}', 'customerApproval')->whereNumber('id')->whereNumber('mid')->name('conversations.approval');
            Route::get('chamadas/config', 'callConfig')->name('calls.config');
            Route::post('conversas/{id}/chamada', 'customerCall')->whereNumber('id')->middleware('throttle:240,1')->name('conversations.call');
        });
        Route::prefix('marceneiro/painel/{workshop}')->whereNumber('workshop')->name('marceneiro.panel.')->controller(MarceneiroOpsController::class)->group(function () {
            Route::post('conversas/{id}/anexo', 'panelAttach')->whereNumber('id')->middleware('throttle:30,1')->name('conversations.attach');
            Route::get('conversas/{id}/anexos/{mid}', 'panelFile')->whereNumber('id')->whereNumber('mid')->name('conversations.file');
            Route::post('conversas/{id}/aprovacao', 'panelApproval')->whereNumber('id')->name('conversations.approval');
            Route::post('conversas/{id}/chamada', 'panelCall')->whereNumber('id')->middleware('throttle:240,1')->name('conversations.call');
            Route::get('producao', 'board')->name('production');
            Route::put('producao/{id}', 'moveCard')->whereNumber('id')->name('production.move');
            Route::get('estoque', 'stock')->name('stock');
            Route::post('estoque/movimentos', 'stockMove')->name('stock.move');
            Route::put('estoque/{id}', 'stockItem')->whereNumber('id')->name('stock.item');
            Route::get('financeiro', 'finance')->name('finance');
            Route::post('financeiro', 'financeSave')->name('finance.store');
            Route::put('financeiro/{id}', 'financeSave')->whereNumber('id')->name('finance.update');
            Route::get('financeiro/fluxo', 'cashflow')->name('finance.cashflow');
            Route::get('relatorios', 'reports')->name('reports');
            Route::get('garantias', 'warranties')->name('warranties');
            Route::put('garantias/{id}', 'warrantyStatus')->whereNumber('id')->name('warranties.update');
        });
        Route::prefix('marceneiro/painel/{workshop}')->whereNumber('workshop')->name('marceneiro.panel.')->controller(MarceneiroCommerceController::class)->group(function () {
            Route::get('projetos/{id}/orcamentos', 'quotes')->whereNumber('id')->name('projects.quotes');
            Route::post('projetos/{id}/orcamentos/previa', 'previewQuote')->whereNumber('id')->middleware('throttle:60,1')->name('projects.quotes.preview');
            Route::post('projetos/{id}/orcamentos', 'storeQuote')->whereNumber('id')->name('projects.quotes.store');
            Route::post('orcamentos/{quoteId}/enviar', 'sendQuote')->whereNumber('quoteId')->name('quotes.send');
            Route::get('vendas', 'orders')->name('orders');
            Route::get('vendas/{orderId}', 'order')->whereNumber('orderId')->name('orders.show');
            Route::post('vendas/{orderId}/situacao', 'orderStatus')->whereNumber('orderId')->name('orders.status');
            Route::post('vendas/{orderId}/baixa-manual', 'offlinePayment')->whereNumber('orderId')->name('orders.offline');
            Route::post('vendas/{orderId}/estorno', 'refund')->whereNumber('orderId')->middleware('throttle:10,1')->name('orders.refund');
            Route::get('pagamentos/conta', 'account')->name('payments.account');
            Route::post('pagamentos/conectar', 'connect')->name('payments.connect');
            Route::delete('pagamentos/conta', 'disconnect')->name('payments.disconnect');
        });
        Route::prefix('marceneiro/painel/{workshop}')->whereNumber('workshop')->name('marceneiro.panel.')->controller(MarceneiroProductionController::class)->group(function () {
            Route::get('catalogo/materiais', 'materials')->name('catalog.materials');
            Route::post('catalogo/materiais', 'saveMaterial')->name('catalog.materials.store');
            Route::put('catalogo/materiais/{id}', 'saveMaterial')->whereNumber('id')->name('catalog.materials.update');
            Route::put('catalogo/materiais/{id}/preco', 'priceMaterial')->whereNumber('id')->name('catalog.materials.price');
            Route::get('catalogo/ferragens', 'hardware')->name('catalog.hardware');
            Route::post('catalogo/ferragens', 'saveHardware')->name('catalog.hardware.store');
            Route::put('catalogo/ferragens/{id}', 'saveHardware')->whereNumber('id')->name('catalog.hardware.update');
            Route::get('retalhos', 'offcuts')->name('offcuts');
            Route::post('retalhos', 'saveOffcut')->name('offcuts.store');
            Route::put('retalhos/{id}', 'saveOffcut')->whereNumber('id')->name('offcuts.update');
            Route::get('projetos/{id}/materiais', 'projectMaterials')->whereNumber('id')->name('projects.materials');
            Route::put('projetos/{id}/materiais', 'setProjectMaterials')->whereNumber('id')->name('projects.materials.save');
            Route::get('projetos/{id}/plano-corte', 'cuttingPlan')->whereNumber('id')->name('projects.plan');
            Route::post('projetos/{id}/plano-corte', 'generatePlan')->whereNumber('id')->middleware('throttle:20,1')->name('projects.plan.generate');
            Route::post('projetos/{id}/plano-corte/{planId}/finalizar', 'finalizePlan')->whereNumber('id')->whereNumber('planId')->name('projects.plan.finalize');
            Route::get('projetos/{id}/lista-materiais', 'bom')->whereNumber('id')->name('projects.bom');
            Route::get('projetos/{id}/montagem', 'assembly')->whereNumber('id')->name('projects.assembly');
            Route::get('projetos/{id}/etiquetas', 'labels')->whereNumber('id')->name('projects.labels');
            Route::post('projetos/{id}/etiquetas/impressas', 'labelsPrinted')->whereNumber('id')->name('projects.labels.printed');
            Route::get('projetos/{id}/documentos', 'documents')->whereNumber('id')->name('projects.documents');
            Route::post('projetos/{id}/documentos', 'releaseDocument')->whereNumber('id')->name('projects.documents.release');
        });
        // Marceneiros da Quebrada: painel da marcenaria (tenant; permissão conferida em cada ação)
        Route::prefix('marceneiro/painel/{workshop}')->whereNumber('workshop')->name('marceneiro.panel.')->controller(MarceneiroPanelController::class)->group(function () {
            Route::get('/', 'show')->name('show');
            Route::put('/', 'update')->name('update');
            Route::post('publicar', 'submit')->name('submit');
            Route::post('imagem', 'image')->middleware('throttle:20,1')->name('image');
            Route::post('servicos', 'offeringSave')->name('offerings.store');
            Route::put('servicos/{id}', 'offeringSave')->whereNumber('id')->name('offerings.update');
            Route::delete('servicos/{id}', 'offeringDelete')->whereNumber('id')->name('offerings.destroy');
            Route::get('portfolio', 'portfolio')->name('portfolio');
            Route::post('portfolio', 'portfolioSave')->name('portfolio.store');
            Route::put('portfolio/{id}', 'portfolioSave')->whereNumber('id')->name('portfolio.update');
            Route::delete('portfolio/{id}', 'portfolioDelete')->whereNumber('id')->name('portfolio.destroy');
            Route::post('portfolio/{id}/midia', 'portfolioMedia')->whereNumber('id')->middleware('throttle:60,1')->name('portfolio.media');
            Route::delete('midia/{mediaId}', 'mediaDelete')->whereNumber('mediaId')->name('media.destroy');
            Route::get('pedidos', 'leads')->name('leads');
            Route::post('pedidos/{id}/situacao', 'leadStatus')->whereNumber('id')->name('leads.status');
            Route::get('clientes', 'customers')->name('customers');
            Route::post('clientes', 'customerSave')->name('customers.store');
            Route::put('clientes/{id}', 'customerSave')->whereNumber('id')->name('customers.update');
            Route::get('visitas', 'visits')->name('visits');
            Route::post('visitas/{id}/{action}', 'visitAction')->whereNumber('id')->where('action', 'confirmar|concluir|cancelar')->name('visits.action');
            Route::put('agenda', 'availability')->name('availability');
            Route::get('conversas', 'conversations')->name('conversations');
            Route::get('conversas/{id}', 'conversation')->whereNumber('id')->name('conversations.show');
            Route::post('conversas/{id}', 'send')->whereNumber('id')->middleware('throttle:60,1')->name('conversations.send');
            Route::get('equipe', 'members')->name('members');
            Route::post('equipe', 'invite')->middleware('throttle:20,60')->name('members.invite');
            Route::put('equipe/{id}', 'memberRole')->whereNumber('id')->name('members.role');
            Route::delete('equipe/{id}', 'memberRemove')->whereNumber('id')->name('members.destroy');
            Route::get('avaliacoes', 'reviews')->name('reviews');
            Route::post('avaliacoes/{id}/resposta', 'reviewReply')->whereNumber('id')->name('reviews.reply');
        });
        Route::prefix('admin/tv')->name('admin.tv.')->group(function () {
            Route::controller(TvAdminController::class)->group(function () {
                Route::get('/', 'overview')->name('overview');
                Route::get('programas', 'index')->name('programs');
                Route::post('programas', 'save')->middleware('throttle:60,1,tv-programs-store')->name('programs.store');
                Route::put('programas/ordem', 'order')->name('programs.order');
                Route::prefix('programas/{id}')->whereNumber('id')->name('programs.')->group(function () {
                    Route::get('/', 'show')->name('show');
                    Route::put('/', 'save')->name('update');
                    Route::delete('/', 'destroy')->name('destroy');
                    Route::post('acao', 'act')->name('act');
                    Route::post('duplicar', 'duplicate')->middleware('throttle:30,1,tv-duplicate')->name('duplicate');
                    Route::post('episodios', 'saveEpisode')->name('episodes.store');
                    Route::put('episodios/ordem', 'orderEpisodes')->name('episodes.order');
                    Route::put('episodios/{episode}', 'saveEpisode')->whereNumber('episode')->name('episodes.update');
                    Route::delete('episodios/{episode}', 'destroyEpisode')->whereNumber('episode')->name('episodes.destroy');
                    Route::post('episodios/{episode}/acao', 'actEpisode')->whereNumber('episode')->name('episodes.act');
                });
                Route::get('pessoas', 'people')->name('people');
                Route::post('pessoas', 'savePerson')->middleware('throttle:60,1,tv-people-store')->name('people.store');
                Route::put('pessoas/{id}', 'savePerson')->whereNumber('id')->name('people.update');
                Route::delete('pessoas/{id}', 'destroyPerson')->whereNumber('id')->name('people.destroy');
                Route::post('imagens/{type}/{id}', 'image')->whereIn('type', array_keys(TvImages::TYPES))->whereNumber('id')->middleware('throttle:60,1,tv-images')->name('images.store');
                Route::delete('imagens/{type}/{id}', 'image')->whereIn('type', array_keys(TvImages::TYPES))->whereNumber('id')->name('images.destroy');
            });
            Route::controller(TvUploadController::class)->group(function () {
                Route::get('envios', 'index')->name('uploads');
                Route::post('envios', 'store')->middleware('throttle:30,60,tv-upload')->name('uploads.store');
                Route::get('envios/{id}', 'show')->whereNumber('id')->middleware('throttle:60,1,tv-upload-show')->name('uploads.show');
                Route::delete('envios/{id}', 'destroy')->whereNumber('id')->name('uploads.destroy');
                Route::get('servico-de-video', 'keys')->name('video-service');
                Route::put('servico-de-video', 'saveKeys')->middleware('throttle:20,1,tv-video-service')->name('video-service.update');
            });
            Route::controller(TvGridController::class)->group(function () {
                Route::get('grade', 'index')->name('grid');
                Route::post('grade', 'save')->name('grid.store');
                Route::post('grade/copiar', 'copy')->name('grid.copy');
                Route::put('grade/{id}', 'save')->whereNumber('id')->name('grid.update');
                Route::delete('grade/{id}', 'destroy')->whereNumber('id')->name('grid.destroy');
                Route::get('transmissoes', 'streams')->name('streams');
                Route::post('transmissoes', 'saveStream')->name('streams.store');
                Route::put('transmissoes/{id}', 'saveStream')->whereNumber('id')->name('streams.update');
                Route::delete('transmissoes/{id}', 'destroyStream')->whereNumber('id')->name('streams.destroy');
                Route::post('transmissoes/{id}/acao', 'actStream')->whereNumber('id')->middleware('throttle:30,1,tv-stream-act')->name('streams.act');
            });
            Route::controller(TvSetupController::class)->group(function () {
                Route::get('canais', 'categories')->name('categories');
                Route::post('canais', 'saveCategory')->name('categories.store');
                Route::put('canais/ordem', 'orderCategories')->name('categories.order');
                Route::put('canais/{id}', 'saveCategory')->whereNumber('id')->name('categories.update');
                Route::delete('canais/{id}', 'deleteCategory')->whereNumber('id')->name('categories.destroy');
                Route::get('banners', 'banners')->name('banners');
                Route::post('banners', 'saveBanner')->name('banners.store');
                Route::put('banners/ordem', 'orderBanners')->name('banners.order');
                Route::put('banners/{id}', 'saveBanner')->whereNumber('id')->name('banners.update');
                Route::delete('banners/{id}', 'deleteBanner')->whereNumber('id')->name('banners.destroy');
                Route::get('blocos', 'blocks')->name('blocks');
                Route::post('blocos', 'saveBlock')->name('blocks.store');
                Route::put('blocos/ordem', 'orderBlocks')->name('blocks.order');
                Route::put('blocos/{id}', 'saveBlock')->whereNumber('id')->name('blocks.update');
                Route::delete('blocos/{id}', 'deleteBlock')->whereNumber('id')->name('blocks.destroy');
                Route::get('audiencia', 'stats')->name('stats');
                Route::get('audiencia.csv', 'statsCsv')->middleware('throttle:20,1,tv-csv')->name('stats.csv');
                Route::get('denuncias', 'reports')->name('reports');
                Route::post('denuncias/{id}', 'decideReport')->whereNumber('id')->name('reports.decide');
                Route::get('equipe', 'team')->name('team');
                Route::post('equipe', 'addMember')->middleware('throttle:30,1,tv-team-store')->name('team.store');
                Route::delete('equipe/{id}', 'removeMember')->whereNumber('id')->name('team.destroy');
                Route::get('configuracoes', 'settings')->name('settings');
                Route::put('configuracoes', 'saveSettings')->name('settings.update');
                Route::get('auditoria', 'audit')->name('audit');
            });
        });
        Route::prefix('admin/mecanicos')->name('admin.mecanicos.')->controller(MecanicosAdminController::class)->group(function () {
            Route::get('/', 'overview')->name('overview');
            Route::get('oficinas', 'workshops')->name('workshops');
            Route::post('oficinas', 'createWorkshop')->middleware('throttle:30,1,me-workshops-store')->name('workshops.store');
            Route::get('oficinas/{id}', 'workshop')->whereNumber('id')->name('workshops.show');
            Route::delete('oficinas/{id}', 'deleteWorkshop')->whereNumber('id')->name('workshops.destroy');
            Route::post('oficinas/{id}/decidir', 'decide')->whereNumber('id')->name('workshops.decide');
            Route::post('oficinas/{id}/propriedade', 'ownership')->whereNumber('id')->name('workshops.ownership');
            Route::post('oficinas/{id}/destaque', 'feature')->whereNumber('id')->name('workshops.feature');
            Route::get('categorias', 'categories')->name('categories');
            Route::post('categorias', 'saveCategory')->name('categories.store');
            Route::put('categorias/ordem', 'orderCategories')->name('categories.order');
            Route::put('categorias/{id}', 'saveCategory')->whereNumber('id')->name('categories.update');
            Route::delete('categorias/{id}', 'deleteCategory')->whereNumber('id')->name('categories.destroy');
            Route::get('cidades', 'cities')->name('cities');
            Route::post('cidades', 'saveCity')->name('cities.store');
            Route::put('cidades/{id}', 'saveCity')->whereNumber('id')->name('cities.update');
            Route::get('conteudo/{type}', 'content')->whereIn('type', ['fotos', 'videos', 'servicos', 'avaliacoes'])->name('content');
            Route::post('conteudo/{type}/{id}/ocultar', 'hide')->whereIn('type', ['fotos', 'videos', 'servicos', 'avaliacoes'])->whereNumber('id')->name('content.hide');
            Route::get('denuncias', 'reports')->name('reports');
            Route::post('denuncias/{id}', 'decideReport')->whereNumber('id')->name('reports.decide');
            Route::get('agendamentos', 'bookings')->name('bookings');
            Route::get('usuarios', 'people')->name('people');
            Route::post('administradores', 'addAdmin')->middleware('throttle:30,1,me-admins-store')->name('admins.store');
            Route::delete('administradores/{id}', 'removeAdmin')->whereNumber('id')->name('admins.destroy');
            Route::get('integracoes', 'integrations')->name('integrations');
            Route::get('relatorio.csv', 'report')->middleware('throttle:20,1,me-report')->name('report');
            Route::get('auditoria', 'audit')->name('audit');
        });
        Route::prefix('admin/botecos')->name('admin.botecos.')->group(function () {
            Route::controller(BotecosAdminController::class)->group(function () {
                Route::get('/', 'overview')->name('overview');
                Route::get('estabelecimentos', 'places')->name('places');
                Route::get('estabelecimentos/{id}', 'place')->whereNumber('id')->name('places.show');
                Route::post('estabelecimentos/{id}/decidir', 'decide')->whereNumber('id')->name('places.decide');
                Route::post('estabelecimentos/{id}/plano', 'plan')->whereNumber('id')->name('places.plan');
                Route::post('fotos/{id}/ocultar', 'hidePhoto')->whereNumber('id')->name('photos.hide');
                Route::get('categorias', 'categories')->name('categories');
                Route::post('categorias', 'saveCategory')->name('categories.store');
                Route::put('categorias/{id}', 'saveCategory')->whereNumber('id')->name('categories.update');
                Route::get('cidades', 'cities')->name('cities');
                Route::post('cidades', 'saveCity')->name('cities.store');
                Route::put('cidades/{id}', 'saveCity')->whereNumber('id')->name('cities.update');
                Route::post('coordenadores', 'addCoordinator')->middleware('throttle:30,1')->name('coordinators.store');
                Route::delete('coordenadores/{id}', 'removeCoordinator')->whereNumber('id')->name('coordinators.destroy');
                Route::get('indicadores', 'indicators')->name('indicators');
                Route::get('bairros', 'neighborhoods')->name('neighborhoods');
                Route::post('bairros', 'saveNeighborhood')->name('neighborhoods.store');
                Route::put('bairros/{id}', 'saveNeighborhood')->whereNumber('id')->name('neighborhoods.update');
                Route::delete('bairros/{id}', 'deleteNeighborhood')->whereNumber('id')->name('neighborhoods.destroy');
                Route::get('patrocinadores', 'sponsors')->name('sponsors');
                Route::post('patrocinadores', 'saveSponsor')->name('sponsors.store');
                Route::put('patrocinadores/{id}', 'saveSponsor')->whereNumber('id')->name('sponsors.update');
                Route::post('patrocinadores/{id}/logo', 'sponsorLogo')->whereNumber('id')->name('sponsors.logo');
                Route::get('planos', 'plans')->name('plans');
                Route::post('planos', 'savePlan')->name('plans.store');
                Route::put('planos/{id}', 'savePlan')->whereNumber('id')->name('plans.update');
                Route::get('relatorios/{type}', 'report')->where('type', '[a-z]+')->middleware('throttle:20,1')->name('reports.show');
            });
            Route::controller(BotecosContestController::class)->name('contest.')->group(function () {
                Route::get('edicoes', 'editions')->name('editions');
                Route::post('edicoes', 'saveEdition')->name('editions.store');
                Route::prefix('edicoes/{id}')->whereNumber('id')->group(function () {
                    Route::put('/', 'saveEdition')->name('editions.update');
                    Route::post('publicar', 'publishEdition')->name('editions.publish');
                    Route::post('capa', 'cover')->name('editions.cover');
                    Route::get('inscricoes', 'entries')->name('entries');
                    Route::get('jurados', 'jurors')->name('jurors');
                    Route::post('jurados', 'inviteJuror')->middleware('throttle:60,1')->name('jurors.store');
                    Route::delete('jurados/{juror}', 'removeJuror')->whereNumber('juror')->name('jurors.destroy');
                    Route::get('visitas', 'visits')->name('visits');
                    Route::post('visitas', 'assignVisits')->name('visits.store');
                    Route::post('visitas/distribuir', 'distributeVisits')->name('visits.distribute');
                    Route::get('avaliacoes', 'evaluations')->name('evaluations');
                    Route::get('classificacao', 'ranking')->name('ranking');
                    Route::post('resultado', 'publishResults')->name('results.publish');
                    Route::post('reabrir', 'reopen')->name('results.reopen');
                    Route::get('premios', 'prizes')->name('prizes');
                    Route::post('premios', 'savePrize')->name('prizes.store');
                    Route::put('premios/{prize}', 'savePrize')->whereNumber('prize')->name('prizes.update');
                    Route::delete('premios/{prize}', 'deletePrize')->whereNumber('prize')->name('prizes.destroy');
                    Route::post('premios/{prize}/conceder', 'grant')->whereNumber('prize')->name('prizes.grant');
                });
                Route::post('inscricoes/{entry}/decidir', 'decideEntry')->whereNumber('entry')->name('entries.decide');
                Route::patch('visitas/{visit}', 'scheduleVisit')->whereNumber('visit')->name('visits.update');
                Route::delete('visitas/{visit}', 'removeVisit')->whereNumber('visit')->name('visits.destroy');
                Route::post('avaliacoes/{evaluation}/anular', 'voidEvaluation')->whereNumber('evaluation')->name('evaluations.void');
                Route::post('vencedores/{award}/entrega', 'deliver')->whereNumber('award')->name('awards.deliver');
            });
        });
        Route::prefix('admin/barbearia')->name('admin.barbearia.')->controller(BarbeariaAdminController::class)->group(function () {
            Route::get('/', 'overview')->name('overview');
            Route::get('barbearias', 'shops')->name('shops');
            Route::post('barbearias/{id}/suspender', 'suspend')->whereNumber('id')->name('suspend');
            Route::get('denuncias', 'reports')->name('reports');
            Route::post('denuncias/{type}/{id}', 'moderate')->where('type', 'post|comment|review')->whereNumber('id')->name('moderate');
            Route::post('loja/ligar', 'storeConnect')->name('store.connect');
            Route::post('loja/sincronizar', 'storeSync')->middleware('throttle:6,1')->name('store.sync');
            Route::get('loja/produtos', 'storeProducts')->name('store.products');
            Route::post('loja/produtos/{id}/destaque', 'feature')->whereNumber('id')->name('store.feature');
        });
        Route::prefix('admin/marcenaria')->name('admin.marcenaria.')->controller(MarcenariaAdminController::class)->group(function () {
            Route::get('/', 'overview')->name('overview');
            Route::get('vitrines', 'workshops')->name('workshops');
            Route::get('vitrines/{id}', 'workshop')->whereNumber('id')->name('workshops.show');
            Route::post('vitrines/{id}/decidir', 'decide')->whereNumber('id')->name('workshops.decide');
            Route::get('regras', 'settings')->name('settings');
            Route::put('regras', 'saveSettings')->name('settings.save');
            Route::get('planos', 'plans')->name('plans');
            Route::post('planos', 'savePlan')->name('plans.store');
            Route::put('planos/{id}', 'savePlan')->whereNumber('id')->name('plans.update');
            Route::post('especialidades', 'saveSpecialty')->name('specialties.store');
            Route::put('especialidades/{id}', 'saveSpecialty')->whereNumber('id')->name('specialties.update');
            Route::get('fornecedores', 'suppliers')->name('suppliers');
            Route::post('fornecedores/{id}/decidir', 'decideSupplier')->whereNumber('id')->name('suppliers.decide');
            Route::get('projetos-digitais', 'digital')->name('digital');
            Route::post('projetos-digitais/{id}/suspender', 'suspendDigital')->whereNumber('id')->name('digital.suspend');
            Route::get('assinaturas', 'subscriptions')->name('subscriptions');
            Route::post('vitrines/{id}/plano', 'activatePlan')->whereNumber('id')->name('plans.activate');
            Route::post('vitrines/{id}/plano/cancelar', 'cancelPlan')->whereNumber('id')->name('plans.cancel');
            Route::get('prontidao', 'readiness')->name('readiness');
            Route::put('vitrines/{id}/modulos', 'workshopModules')->whereNumber('id')->name('workshops.modules');
            Route::get('cobrancas', 'charges')->name('charges');
            Route::put('cobrancas/{feature}', 'saveCharge')->where('feature', '[a-z_]+')->name('charges.save');
            Route::post('carteiras', 'walletEntry')->name('wallets.entry');
            Route::get('uso', 'usage')->name('usage');
            Route::get('seguranca', 'security')->name('security');
            Route::get('suporte', 'support')->name('support');
            Route::get('suporte/{id}', 'supportShow')->whereNumber('id')->name('support.show');
            Route::post('suporte/{id}', 'supportReply')->whereNumber('id')->name('support.reply');
        });

        // Motorista da Quebrada: passageiro
        Route::prefix('motorista')->name('motorista.')->controller(MotoristaRideController::class)->group(function () {
            Route::get('eu', 'me')->name('me');
            Route::post('cotacao', 'quote')->middleware('throttle:40,1')->name('quote');
            Route::get('corridas', 'index')->name('rides');
            Route::post('corridas', 'store')->middleware('throttle:10,1')->name('rides.store');
            Route::get('corridas/atual', 'current')->name('rides.current');
            Route::get('corridas/{id}', 'show')->whereNumber('id')->name('rides.show');
            Route::post('corridas/{id}/cancelar', 'cancel')->whereNumber('id')->name('rides.cancel');
            Route::post('corridas/{id}/mensagens', 'message')->whereNumber('id')->middleware('throttle:30,1')->name('rides.message');
            Route::post('corridas/{id}/avaliar', 'rate')->whereNumber('id')->name('rides.rate');
            Route::get('cupons', 'coupons')->name('coupons');
            Route::post('cupons/{id}/usado', 'couponUsed')->whereNumber('id')->name('coupons.used');
        });
        // Motorista da Quebrada: painel do motorista
        Route::prefix('motorista/painel')->name('motorista.driver.')->controller(MotoristaDriverController::class)->group(function () {
            Route::get('/', 'show')->name('show');
            Route::put('/', 'save')->name('save');
            Route::put('pagamentos', 'payments')->name('payments');
            Route::post('veiculos', 'vehicleStore')->name('vehicles.store');
            Route::put('veiculos/{id}', 'vehicleUpdate')->whereNumber('id')->name('vehicles.update');
            Route::delete('veiculos/{id}', 'vehicleDelete')->whereNumber('id')->name('vehicles.destroy');
            Route::post('documentos', 'doc')->middleware('throttle:30,60')->name('docs');
            Route::put('tarifas/{category}', 'tariff')->where('category', 'car|moto|delivery|xl|freight')->name('tariff');
            Route::patch('tarifas/{category}/km', 'tariffKm')->where('category', 'car|moto|delivery|xl|freight')->middleware('throttle:30,1')->name('tariff.km');
            Route::post('tarifas/simular', 'simulate')->name('tariff.simulate');
            Route::get('demanda/{category}', 'demand')->where('category', 'car|moto|delivery|xl|freight')->middleware('throttle:30,1')->name('demand');
            Route::post('enviar', 'submit')->name('submit');
            Route::post('online', 'online')->name('online');
            Route::post('offline', 'offline')->name('offline');
            Route::post('posicao', 'ping')->middleware('throttle:30,1')->name('ping');
            Route::get('corridas', 'rides')->name('rides');
            Route::get('corridas/{id}', 'rideShow')->whereNumber('id')->name('rides.show');
            Route::post('corridas/{id}/mensagens', 'message')->whereNumber('id')->middleware('throttle:30,1')->name('rides.message');
            Route::post('corridas/{id}/avaliar', 'rate')->whereNumber('id')->name('rides.rate');
            Route::post('corridas/{id}/{action}', 'rideAction')->whereNumber('id')->where('action', 'aceitar|recusar|cheguei|iniciar|concluir|cancelar')->name('rides.action');
            Route::get('ganhos', 'earnings')->name('earnings');
            Route::get('promocoes', 'promos')->name('promos');
            Route::post('promocoes/{id}', 'promoJoin')->whereNumber('id')->name('promos.join');
            Route::get('mercadopago', 'mp')->name('mp');
            Route::post('mercadopago/conectar', 'mpConnect')->name('mp.connect');
            Route::delete('mercadopago', 'mpDisconnect')->name('mp.disconnect');
        });
        Route::prefix('admin/motorista')->name('admin.motorista.')->controller(MotoristaAdminController::class)->group(function () {
            Route::get('/', 'overview')->name('overview');
            Route::get('motoristas', 'index')->name('drivers');
            Route::get('motoristas/{id}', 'show')->whereNumber('id')->name('drivers.show');
            Route::post('motoristas/{id}/decidir', 'decide')->whereNumber('id')->name('drivers.decide');
            Route::get('documentos/{id}', 'docFile')->whereNumber('id')->name('docs.file');
            Route::post('documentos/{id}', 'docDecide')->whereNumber('id')->name('docs.decide');
            Route::post('veiculos/{id}', 'vehicleDecide')->whereNumber('id')->name('vehicles.decide');
            Route::get('radar', 'radar')->name('radar');
            Route::get('corridas', 'rides')->name('rides');
            Route::get('promocoes', 'promos')->name('promos');
            Route::post('promocoes', 'promoStore')->name('promos.store');
            Route::put('promocoes/{id}', 'promoUpdate')->whereNumber('id')->name('promos.update');
            Route::delete('promocoes/{id}', 'promoDelete')->whereNumber('id')->name('promos.destroy');
        });

        // Eventos da Quebrada: parceiro, coberturas, agenda, curtir, comentar, "Me achei!"
        Route::prefix('eventos')->name('eventos.')->controller(EventosMeController::class)->group(function () {
            Route::get('me', 'me')->name('me');
            Route::post('me/parceiro', 'apply')->middleware('throttle:10,60')->name('apply');
            Route::post('me/parceiro/avatar', 'avatar')->name('avatar');
            Route::get('me/coberturas', 'coverages')->name('my.coverages');
            Route::post('me/coberturas', 'coverageStore')->middleware('throttle:30,60')->name('my.coverages.store');
            Route::get('me/coberturas/{id}', 'coverageShow')->whereNumber('id')->name('my.coverages.show');
            Route::put('me/coberturas/{id}', 'coverageUpdate')->whereNumber('id')->name('my.coverages.update');
            Route::delete('me/coberturas/{id}', 'coverageDelete')->whereNumber('id')->name('my.coverages.destroy');
            Route::post('me/coberturas/{id}/enviar', 'coverageSubmit')->whereNumber('id')->name('my.coverages.submit');
            Route::get('me/coberturas/{id}/fotos', 'photos')->whereNumber('id')->name('my.photos');
            Route::post('me/coberturas/{id}/fotos', 'photoUpload')->whereNumber('id')->middleware('throttle:900,60')->name('my.photos.upload');
            Route::post('me/coberturas/{id}/capa', 'cover')->whereNumber('id')->name('my.cover');
            Route::post('me/coberturas/{id}/fotos/ordem', 'order')->whereNumber('id')->name('my.photos.order');
            Route::put('me/fotos/{id}', 'photoUpdate')->whereNumber('id')->name('my.photos.update');
            Route::delete('me/fotos/{id}', 'photoDelete')->whereNumber('id')->name('my.photos.destroy');
            Route::get('me/eventos', 'events')->name('my.events');
            Route::post('me/eventos', 'eventStore')->middleware('throttle:30,60')->name('my.events.store');
            Route::get('me/eventos/{id}', 'eventShow')->whereNumber('id')->name('my.events.show');
            Route::put('me/eventos/{id}', 'eventUpdate')->whereNumber('id')->name('my.events.update');
            Route::delete('me/eventos/{id}', 'eventDelete')->whereNumber('id')->name('my.events.destroy');
            Route::post('me/eventos/{id}/cancelar', 'eventCancel')->whereNumber('id')->name('my.events.cancel');
            Route::post('me/eventos/{id}/flyer', 'flyer')->whereNumber('id')->name('my.events.flyer');
            Route::post('curtir', 'like')->middleware('throttle:120,1')->name('like');
            Route::post('coberturas/{id}/comentarios', 'comment')->whereNumber('id')->name('comment');
            Route::delete('comentarios/{id}', 'commentDelete')->whereNumber('id')->name('comment.destroy');
            Route::post('comentarios/{id}/denunciar', 'commentReport')->whereNumber('id')->middleware('throttle:20,60')->name('comment.report');
            Route::post('fotos/{id}/me-achei', 'tag')->whereNumber('id')->middleware('throttle:120,1')->name('tag');
            Route::get('minhas-fotos', 'myPhotos')->name('my-photos');
        });
        Route::prefix('admin/eventos')->name('admin.eventos.')->controller(EventosAdminController::class)->group(function () {
            Route::get('/', 'overview')->name('overview');
            Route::post('{type}/{id}/decidir', 'review')->where('type', 'parceiro|cobertura|evento')->whereNumber('id')->name('review');
            Route::post('remocoes/{id}', 'removal')->whereNumber('id')->name('removal');
            Route::post('comentarios/{id}', 'comment')->whereNumber('id')->name('comment');
            Route::post('fotos/{id}/ocultar', 'hidePhoto')->whereNumber('id')->name('photo');
        });

        // Cursos da Quebrada: progresso e administração
        Route::get('cursos/meus', [CoursesController::class, 'mine'])->name('cursos.mine');
        Route::post('cursos/aulas/{id}/progresso', [CoursesController::class, 'progress'])->whereNumber('id')->middleware('throttle:120,1')->name('cursos.progress');
        Route::prefix('admin/cursos')->name('admin.cursos.')->controller(CoursesAdminController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::post('video-preview', 'preview')->name('preview');
            Route::post('content-preview', 'contentPreview')->name('content-preview');
            Route::get('{course}', 'show')->whereNumber('course')->name('show');
            Route::put('{course}', 'update')->whereNumber('course')->name('update');
            Route::post('{course}/status', 'status')->whereNumber('course')->name('status');
            Route::delete('{course}', 'destroy')->whereNumber('course')->name('destroy');
            Route::post('{course}/aulas', 'lessonStore')->whereNumber('course')->name('lessons.store');
            Route::post('{course}/aulas/ordem', 'reorder')->whereNumber('course')->name('lessons.order');
            Route::put('aulas/{lesson}', 'lessonUpdate')->whereNumber('lesson')->name('lessons.update');
            Route::delete('aulas/{lesson}', 'lessonDestroy')->whereNumber('lesson')->name('lessons.destroy');
        });

        // Cultura da Quebrada — área logada
        Route::prefix('cultura/me')->name('cultura.me.')->middleware('throttle:messenger')->controller(CulturaMeController::class)->group(function () {
            Route::get('/', 'me')->name('show');
            Route::put('member', 'saveMember')->name('member.save');
            Route::put('profile', 'saveProfile')->name('profile.save');
            Route::put('profile/links', 'saveLinks')->name('profile.links');
            Route::post('profile/photo', 'profilePhoto')->middleware('throttle:imoveis-upload')->name('profile.photo');
            Route::get('resume', 'resume')->name('resume');
            Route::post('credentials', 'saveCredential')->name('credentials.store');
            Route::post('credentials/order', 'reorderCredentials')->name('credentials.order');
            Route::put('credentials/{id}', 'saveCredential')->whereNumber('id')->name('credentials.update');
            Route::delete('credentials/{id}', 'deleteCredential')->whereNumber('id')->name('credentials.destroy');
            Route::post('credentials/{id}/photo', 'credentialPhoto')->whereNumber('id')->middleware('throttle:imoveis-upload')->name('credentials.photo');
            Route::post('activities', 'saveActivity')->name('activities.store');
            Route::put('activities/{id}', 'saveActivity')->whereNumber('id')->name('activities.update');
            Route::delete('activities/{id}', 'deleteActivity')->whereNumber('id')->name('activities.destroy');
            Route::get('media/{id}', 'mediaStatus')->whereNumber('id')->name('media.show');
            Route::get('feed', 'feed')->name('feed');
            Route::get('following', 'following')->name('following');
            Route::post('posts', 'createPost')->name('posts.store');
            Route::post('posts/{id}/photos', 'postPhoto')->whereNumber('id')->middleware('throttle:imoveis-upload')->name('posts.photos');
            Route::delete('posts/{id}', 'deletePost')->whereNumber('id')->name('posts.destroy');
            Route::post('posts/{id}/like', 'like')->whereNumber('id')->name('posts.like');
            Route::post('posts/{id}/comments', 'comment')->whereNumber('id')->name('posts.comments.store');
            Route::delete('comments/{id}', 'deleteComment')->whereNumber('id')->name('comments.destroy');
            Route::post('follow/{profileId}', 'follow')->whereNumber('profileId')->name('follow');
            Route::post('reports', 'report')->name('reports.store');
            Route::get('groups', 'myGroups')->name('groups.index');
            Route::post('groups', 'createGroup')->name('groups.store');
            Route::patch('groups/{id}', 'updateGroup')->whereNumber('id')->name('groups.update');
            Route::post('groups/{id}/join', 'joinGroup')->whereNumber('id')->name('groups.join');
            Route::delete('groups/{id}/join', 'leaveGroup')->whereNumber('id')->name('groups.leave');
            Route::get('groups/{id}/members', 'groupMembers')->whereNumber('id')->name('groups.members');
            Route::post('groups/{id}/members/{userId}', 'manageMember')->whereNumber(['id', 'userId'])->name('groups.members.manage');
            Route::get('shows', 'myShows')->name('shows.index');
            Route::post('shows', 'createShow')->name('shows.store');
            Route::put('shows/{id}', 'updateShow')->whereNumber('id')->name('shows.update');
            Route::post('shows/{id}/cancel', 'cancelShow')->whereNumber('id')->name('shows.cancel');
            Route::post('shows/{id}/rsvp', 'rsvp')->whereNumber('id')->name('shows.rsvp');
            Route::post('artists/{profileId}/bookings', 'requestBooking')->whereNumber('profileId')->name('bookings.store');
            Route::get('bookings/sent', 'sentBookings')->name('bookings.sent');
            Route::get('bookings/received', 'receivedBookings')->name('bookings.received');
            Route::post('bookings/{id}/reply', 'replyBooking')->whereNumber('id')->name('bookings.reply');
            Route::post('bookings/{id}/read', 'readBooking')->whereNumber('id')->name('bookings.read');
            Route::post('bookings/{id}/cancel', 'cancelBooking')->whereNumber('id')->name('bookings.cancel');
        });
        Route::prefix('cultura/me/projects')->name('cultura.me.projects.')->controller(CulturaProjectsController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('{id}', 'show')->whereNumber('id')->name('show');
            Route::patch('{id}', 'update')->whereNumber('id')->name('update');
            Route::delete('{id}', 'destroy')->whereNumber('id')->name('destroy');
            Route::post('{id}/advisory', 'requestAdvisory')->whereNumber('id')->name('advisory');
            Route::post('{id}/notes', 'note')->whereNumber('id')->name('notes.store');
        });

        // Agenda dos Antigos — organizador e "Vou"
        Route::prefix('carangos/me/events')->name('carangos.me.events.')->controller(CarEventsController::class)->group(function () {
            Route::get('/', 'mineIndex')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('going', 'going')->name('going');
            Route::get('{id}', 'mineShow')->whereNumber('id')->name('show');
            Route::patch('{id}', 'update')->whereNumber('id')->name('update');
            Route::delete('{id}', 'destroy')->whereNumber('id')->name('destroy');
            Route::post('{id}/updates', 'postUpdate')->whereNumber('id')->name('updates.store');
            Route::post('{id}/cancel', 'cancel')->whereNumber('id')->name('cancel');
            Route::post('{id}/rsvp', 'rsvp')->whereNumber('id')->name('rsvp');
            Route::post('{id}/photos', 'uploadPhoto')->whereNumber('id')->middleware('throttle:imoveis-upload')->name('photos.store');
            Route::put('{id}/photos/order', 'reorderPhotos')->whereNumber('id')->name('photos.order');
            Route::delete('{id}/photos/{photoId}', 'deletePhoto')->whereNumber(['id', 'photoId'])->name('photos.destroy');
        });

        // Profissionais da Quebrada — painel do profissional
        Route::prefix('profissionais/me')->name('profissionais.me.')->controller(ProsMeController::class)->group(function () {
            Route::get('/', 'me')->name('show');
            Route::put('profile', 'saveProfile')->name('profile.save');
            Route::post('photo', 'photo')->middleware('throttle:imoveis-upload')->name('photo');
            Route::delete('portfolio/{id}', 'deletePortfolio')->whereNumber('id')->name('portfolio.destroy');
            Route::put('portfolio/order', 'orderPortfolio')->name('portfolio.order');
            Route::post('document', 'document')->middleware('throttle:imoveis-upload')->name('document');
            Route::post('licenses', 'addLicense')->middleware('throttle:imoveis-upload')->name('licenses.store');
            Route::delete('licenses/{id}', 'deleteLicense')->whereNumber('id')->name('licenses.destroy');
            Route::get('services', 'services')->name('services.index');
            Route::post('services', 'saveService')->name('services.store');
            Route::put('services/{id}', 'saveService')->whereNumber('id')->name('services.update');
            Route::delete('services/{id}', 'deleteService')->whereNumber('id')->name('services.destroy');
            Route::get('agenda', 'agenda')->name('agenda');
            Route::put('agenda', 'saveAgenda')->name('agenda.save');
            Route::post('time-off', 'addTimeOff')->name('time-off.store');
            Route::delete('time-off/{id}', 'deleteTimeOff')->whereNumber('id')->name('time-off.destroy');
            Route::get('leads', 'leads')->name('leads');
            Route::post('leads/{id}/quote', 'quote')->whereNumber('id')->middleware('throttle:30,60')->name('leads.quote');
            Route::get('quotes', 'quotes')->name('quotes');
            Route::post('quotes/{id}/withdraw', 'withdraw')->whereNumber('id')->name('quotes.withdraw');
            Route::get('orders', 'orders')->name('orders');
            Route::post('orders/{id}/{action}', 'orderAction')->whereNumber('id')->whereIn('action', ['accept', 'decline', 'cancel', 'done'])->name('orders.action');
            Route::get('reviews', 'reviews')->name('reviews');
            Route::post('reviews/{id}/reply', 'reply')->whereNumber('id')->name('reviews.reply');
            Route::get('billing', 'billing')->name('billing');
            Route::post('available', 'available')->middleware('throttle:20,1')->name('available');
            Route::post('available/ping', 'availablePing')->middleware('throttle:10,1')->name('available.ping');
            Route::post('unavailable', 'unavailable')->name('unavailable');
            Route::post('busy', 'busy')->middleware('throttle:30,1')->name('busy');
            Route::get('resume', 'resume')->name('resume');
            Route::post('credentials', 'credentialStore')->middleware('throttle:30,60')->name('credentials.store');
            Route::post('credentials/{id}', 'credentialUpdate')->whereNumber('id')->middleware('throttle:60,60')->name('credentials.update');
            Route::delete('credentials/{id}', 'credentialDelete')->whereNumber('id')->name('credentials.destroy');
            Route::post('experiences', 'experienceStore')->middleware('throttle:30,60')->name('experiences.store');
            Route::put('experiences/{id}', 'experienceUpdate')->whereNumber('id')->name('experiences.update');
            Route::delete('experiences/{id}', 'experienceDelete')->whereNumber('id')->name('experiences.destroy');
            Route::get('timeline', 'timeline')->name('timeline');
            Route::post('orders/{id}/history', 'orderHistory')->whereNumber('id')->name('orders.history');
        });

        // Profissionais da Quebrada — cliente: pedidos, propostas, contratações, conversas, favoritos, denúncias
        Route::prefix('profissionais')->name('profissionais.')->controller(ProsClientController::class)->group(function () {
            Route::post('requests', 'createRequest')->name('requests.store');
            Route::get('requests', 'myRequests')->name('requests.index');
            Route::get('requests/{id}', 'showRequest')->whereNumber('id')->name('requests.show');
            Route::post('requests/{id}/photos', 'requestPhoto')->whereNumber('id')->middleware('throttle:imoveis-upload')->name('requests.photos');
            Route::post('requests/{id}/close', 'closeRequest')->whereNumber('id')->name('requests.close');
            Route::post('quotes/{id}/accept', 'acceptQuote')->whereNumber('id')->name('quotes.accept');
            Route::post('quotes/{id}/decline', 'declineQuote')->whereNumber('id')->name('quotes.decline');
            Route::post('p/{slug}/hire', 'hire')->where('slug', '[a-z0-9-]+')->name('hire');
            Route::post('p/{slug}/contact', 'contact')->where('slug', '[a-z0-9-]+')->name('contact');
            Route::post('p/{slug}/favorite', 'favorite')->where('slug', '[a-z0-9-]+')->name('favorite');
            Route::get('orders', 'myOrders')->name('orders.index');
            Route::post('orders/{id}/review', 'review')->whereNumber('id')->name('orders.review');
            Route::post('orders/{id}/{action}', 'orderAction')->whereNumber('id')->whereIn('action', ['cancel', 'done'])->name('orders.action');
            Route::get('threads', 'inbox')->name('threads.index');
            Route::get('threads/{id}', 'thread')->whereNumber('id')->name('threads.show');
            Route::post('threads/{id}', 'send')->whereNumber('id')->name('threads.send');
            Route::get('favorites', 'favorites')->name('favorites');
            Route::post('reports', 'report')->name('reports.store');
        });

        // Carangos da Quebrada — anunciante (particular/revenda), contatos e favoritos
        Route::prefix('carangos/me')->name('carangos.me.')->controller(CarangosMeController::class)->group(function () {
            Route::get('advertiser', 'advertiser')->name('advertiser.show');
            Route::put('advertiser', 'saveAdvertiser')->name('advertiser.save');
            Route::get('listings', 'index')->name('listings.index');
            Route::post('listings', 'store')->name('listings.store');
            Route::get('listings/{id}', 'show')->whereNumber('id')->name('listings.show');
            Route::patch('listings/{id}', 'update')->whereNumber('id')->name('listings.update');
            Route::delete('listings/{id}', 'destroy')->whereNumber('id')->name('listings.destroy');
            Route::post('listings/{id}/{action}', 'action')->whereNumber('id')->whereIn('action', ['publish', 'pause', 'renew', 'sold'])->name('listings.action');
            Route::post('listings/{id}/photos', 'uploadPhoto')->whereNumber('id')->middleware('throttle:imoveis-upload')->name('photos.store');
            Route::put('listings/{id}/photos/order', 'reorderPhotos')->whereNumber('id')->name('photos.order');
            Route::delete('listings/{id}/photos/{photoId}', 'deletePhoto')->whereNumber(['id', 'photoId'])->name('photos.destroy');
            Route::get('leads', 'leads')->name('leads.index');
            Route::post('leads/{lead}/read', 'readLead')->whereNumber('lead')->name('leads.read');
            Route::get('favorites', 'favorites')->name('favorites.index');
            Route::post('favorites/{id}', 'toggleFavorite')->whereNumber('id')->name('favorites.toggle');
        });

        // Gambiras da Quebrada — perfil, anúncios, chat e favoritos
        Route::prefix('gambiras/me')->name('gambiras.me.')->controller(GambirasMeController::class)->group(function () {
            Route::get('profile', 'profile')->name('profile.show');
            Route::put('profile', 'saveProfile')->name('profile.save');
            Route::get('listings', 'listings')->name('listings.index');
            Route::post('listings', 'store')->name('listings.store');
            Route::get('listings/tradeable', 'tradeable')->name('listings.tradeable');
            Route::get('listings/{id}', 'listing')->whereNumber('id')->name('listings.show');
            Route::patch('listings/{id}', 'update')->whereNumber('id')->name('listings.update');
            Route::post('listings/{id}/{action}', 'action')->whereNumber('id')->whereIn('action', ['publish', 'pause', 'bump', 'sold', 'remove'])->name('listings.action');
            Route::post('listings/{id}/photos', 'uploadPhoto')->whereNumber('id')->middleware('throttle:imoveis-upload')->name('photos.store');
            Route::put('listings/{id}/photos/order', 'reorderPhotos')->whereNumber('id')->name('photos.order');
            Route::delete('listings/{id}/photos/{photoId}', 'deletePhoto')->whereNumber(['id', 'photoId'])->name('photos.destroy');
            Route::get('chats', 'chats')->name('chats.index');
            Route::post('listings/{id}/chat', 'startChat')->whereNumber('id')->name('chats.start');
            Route::get('chats/{chat}', 'messages')->whereNumber('chat')->name('chats.show');
            Route::post('chats/{chat}/messages', 'send')->whereNumber('chat')->name('chats.send');
            Route::post('chats/{chat}/messages/{message}/answer', 'answer')->whereNumber(['chat', 'message'])->name('chats.answer');
            Route::post('chats/{chat}/deal', 'closeDeal')->whereNumber('chat')->name('chats.deal');
            Route::post('chats/{chat}/review', 'review')->whereNumber('chat')->name('chats.review');
            Route::post('chats/{chat}/archive', 'archive')->whereNumber('chat')->name('chats.archive');
            Route::post('chats/{chat}/report', 'reportChat')->whereNumber('chat')->name('chats.report');
            Route::delete('blocks/{userId}', 'unblock')->whereNumber('userId')->name('blocks.destroy');
            Route::get('favorites', 'favorites')->name('favorites.index');
            Route::post('favorites/{id}', 'toggleFavorite')->whereNumber('id')->name('favorites.toggle');
        });

        // Imóveis da Quebrada — anunciante e favoritos
        Route::prefix('imoveis/me')->name('imoveis.me.')->controller(PropertyOwnerController::class)->group(function () {
            Route::get('advertiser', 'advertiser')->name('advertiser.show');
            Route::put('advertiser', 'saveAdvertiser')->name('advertiser.save');
            Route::get('listings', 'index')->name('listings.index');
            Route::post('listings', 'store')->name('listings.store');
            Route::get('listings/{id}', 'show')->whereNumber('id')->name('listings.show');
            Route::patch('listings/{id}', 'update')->whereNumber('id')->name('listings.update');
            Route::delete('listings/{id}', 'destroy')->whereNumber('id')->name('listings.destroy');
            Route::post('listings/{id}/{action}', 'action')->whereNumber('id')->whereIn('action', ['submit', 'pause', 'renew', 'close'])->name('listings.action');
            Route::post('listings/{id}/photos', 'uploadPhoto')->whereNumber('id')->middleware('throttle:imoveis-upload')->name('photos.store');
            Route::put('listings/{id}/photos/order', 'reorderPhotos')->whereNumber('id')->name('photos.order');
            Route::get('listings/{id}/photos/{photoId}', 'photo')->whereNumber(['id', 'photoId'])->name('photos.show');
            Route::patch('listings/{id}/photos/{photoId}', 'updatePhoto')->whereNumber(['id', 'photoId'])->name('photos.update');
            Route::delete('listings/{id}/photos/{photoId}', 'deletePhoto')->whereNumber(['id', 'photoId'])->name('photos.destroy');
            Route::get('leads', 'leads')->name('leads.index');
            Route::post('leads/{lead}/read', 'readLead')->whereNumber('lead')->name('leads.read');
            Route::get('favorites', 'favorites')->name('favorites.index');
            Route::post('favorites/{id}', 'toggleFavorite')->whereNumber('id')->name('favorites.toggle');
        });

        // Messenger da Daquebrada (conversas 1:1 entre conexões; ver docs/MESSENGER.md)
        Route::prefix('messenger')->name('messenger.')->middleware('throttle:messenger')->controller(MessengerController::class)->group(function () {
            Route::get('me', 'me')->name('me');
            Route::put('me', 'setup')->name('setup');
            Route::post('presence', 'presence')->name('presence');
            Route::delete('presence', 'offline')->name('offline');
            Route::get('summary', 'summary')->name('summary');
            Route::get('people', 'search')->name('people.search');
            Route::get('people/{userId}', 'person')->whereNumber('userId')->name('people.show');
            Route::get('connections', 'connections')->name('connections.index');
            Route::delete('connections/{userId}', 'disconnect')->whereNumber('userId')->name('connections.destroy');
            Route::get('invitations', 'invitations')->name('invitations.index');
            Route::post('invitations', 'invite')->name('invitations.store');
            Route::post('invitations/{connection}/respond', 'respond')->whereNumber('connection')->name('invitations.respond');
            Route::delete('invitations/{connection}', 'withdraw')->whereNumber('connection')->name('invitations.withdraw');
            Route::get('blocks', 'blocked')->name('blocks.index');
            Route::post('blocks/{userId}', 'block')->whereNumber('userId')->name('blocks.store');
            Route::delete('blocks/{userId}', 'unblock')->whereNumber('userId')->name('blocks.destroy');
            Route::get('conversations', 'conversations')->name('conversations.index');
            Route::post('conversations', 'open')->name('conversations.open');
            Route::get('conversations/{conversation}/messages', 'messages')->whereNumber('conversation')->name('messages.index');
            Route::post('conversations/{conversation}/messages', 'send')->whereNumber('conversation')->name('messages.store');
            Route::post('conversations/{conversation}/read', 'read')->whereNumber('conversation')->name('conversations.read');
            Route::post('conversations/{conversation}/typing', 'typing')->whereNumber('conversation')->name('conversations.typing');
            Route::patch('conversations/{conversation}', 'state')->whereNumber('conversation')->name('conversations.state');
            Route::post('conversations/{conversation}/report', 'report')->whereNumber('conversation')->name('conversations.report');
            Route::patch('messages/{message}', 'edit')->whereNumber('message')->name('messages.update');
            Route::delete('messages/{message}', 'destroy')->whereNumber('message')->name('messages.destroy');
        });

        // ── Portal de notícias: pauta de leitor ───────────────────────────
        Route::post('news/tips', [NewsTipController::class, 'store'])->middleware('throttle:news-tips')->name('news.tips.store');

        // ── Site da rádio: ações de ouvintes logados ──────────────────────
        Route::prefix('radio-web')->name('radio-web.')->group(function () {
            Route::post('requests/{requestId}', [RadioPublicController::class, 'submitRequest'])->middleware('throttle:radio-requests')->name('requests.submit');
            Route::get('chat/me', [RadioChatController::class, 'me'])->name('chat.me');
            Route::put('chat/me', [RadioChatController::class, 'saveProfile'])->name('chat.me.save');
            Route::post('chat/rooms/{room}/messages', [RadioChatController::class, 'post'])->middleware('throttle:radio-chat')->name('chat.messages.store');
            Route::post('chat/messages/{message}/report', [RadioChatController::class, 'report'])->middleware('throttle:radio-chat')->name('chat.messages.report');
            Route::get('chat/moderation/reports', [RadioChatController::class, 'reports'])->name('chat.moderation.reports');
            Route::post('chat/moderation/messages/{message}', [RadioChatController::class, 'moderate'])->name('chat.moderation.moderate');
        });

        // ── Conta ─────────────────────────────────────────────────────────
        Route::post('auth/logout', [AccountController::class, 'logout'])->name('auth.logout');
        // Login central do daquebrada.app.br (ADR-087)
        Route::post('auth/logout-all', [AccountController::class, 'logoutAll'])->middleware('throttle:10,1')->name('auth.logout-all');
        Route::post('auth/handoff', [GoogleAuthController::class, 'handoff'])->middleware('throttle:30,1')->name('auth.handoff');
        // Conta central para sistemas externos (ADR-090), desligada por CONNECT_ENABLED
        Route::get('auth/connect/{client}', [ConnectController::class, 'show'])->where('client', '[a-z]+')->name('auth.connect.show');
        Route::post('auth/connect/{client}/authorize', [ConnectController::class, 'authorizeClient'])->where('client', '[a-z]+')->middleware('throttle:30,1')->name('auth.connect.authorize');
        Route::get('me/connections', [ConnectController::class, 'index'])->name('me.connections.index');
        Route::delete('me/connections/{client}', [ConnectController::class, 'destroy'])->where('client', '[a-z]+')->name('me.connections.destroy');
        Route::get('me', [AccountController::class, 'me'])->name('me.show');
        Route::delete('me', [AccountController::class, 'requestDeletion'])->name('me.destroy');
        Route::put('me/profile', [AccountController::class, 'updateProfile'])->name('me.profile');
        Route::get('me/export', [AccountController::class, 'export'])->name('me.export');
        Route::post('me/memberships', [AccountController::class, 'requestMembership'])->name('me.memberships.store');
        Route::get('me/devices', [AccountController::class, 'devices'])->name('me.devices.index');
        Route::delete('me/devices/{tokenId}', [AccountController::class, 'revokeDevice'])->whereNumber('tokenId')->name('me.devices.destroy');

        // ── Operação (motorista/cobrador) ─────────────────────────────────
        Route::prefix('operational')->name('operational.')->group(function () {
            Route::get('context', OperatorContextController::class)->name('context');
            Route::post('vehicles', [VehicleRequestController::class, 'store'])->name('vehicles.store');
            Route::get('sessions/current', [OperationalSessionController::class, 'current'])->name('sessions.current');
            Route::post('sessions', [OperationalSessionController::class, 'store'])->name('sessions.store');
            Route::post('sessions/{session}/positions', [OperationalSessionController::class, 'positions'])
                ->middleware('throttle:tracking')->name('sessions.positions');
            Route::post('sessions/{session}/end', [OperationalSessionController::class, 'end'])->name('sessions.end');
            Route::get('sessions/{session}/overview', DriverOverviewController::class)->name('sessions.overview');
            Route::post('occurrences', [OccurrenceReportController::class, 'store'])->middleware('throttle:occurrences')->name('occurrences.store');
            Route::post('occurrences/{occurrence}/vote', [OccurrenceReportController::class, 'vote'])->middleware('throttle:occurrences')->name('occurrences.vote');
            Route::get('messages', [DriverMessageController::class, 'index'])->name('messages.index');
            Route::post('messages/{company}', [DriverMessageController::class, 'send'])->middleware('throttle:messages')->name('messages.send');
            Route::post('conversations/{conversation}/read', [DriverMessageController::class, 'read'])->name('conversations.read');
            Route::post('occurrences/{occurrence}/photos', [OccurrenceReportController::class, 'photo'])->middleware('throttle:occurrences')->name('occurrences.photos');
        });

        // ── Painel do anunciante ──────────────────────────────────────────
        Route::prefix('advertiser')->name('advertiser.')->group(function () {
            Route::get('profile', [AdvertiserController::class, 'profile'])->name('profile');
            Route::put('profile', [AdvertiserController::class, 'saveProfile'])->name('profile.save');
            Route::get('plans', [AdvertiserController::class, 'plans'])->name('plans');
            Route::get('campaigns', [AdvertiserController::class, 'campaigns'])->name('campaigns.index');
            Route::post('campaigns', [AdvertiserController::class, 'storeCampaign'])->name('campaigns.store');
            Route::post('campaigns/{campaign}/creatives', [AdvertiserController::class, 'storeCreative'])->name('campaigns.creatives.store');
            Route::delete('creatives/{creative}', [AdvertiserController::class, 'destroyCreative'])->name('creatives.destroy');
            Route::post('campaigns/{campaign}/checkout', [AdvertiserController::class, 'checkout'])->name('campaigns.checkout');
            Route::patch('campaigns/{campaign}/pause', [AdvertiserController::class, 'pause'])->name('campaigns.pause');
            Route::post('campaigns/{campaign}/renew', [AdvertiserController::class, 'renew'])->name('campaigns.renew');
            Route::get('campaigns/{campaign}/report', [AdvertiserController::class, 'report'])->name('campaigns.report');
            Route::get('invoices', [AdvertiserController::class, 'invoices'])->name('invoices');
        });

        // ── Rede de comunicação dos profissionais ─────────────────────────
        Route::prefix('network')->name('network.')->group(function () {
            Route::get('rooms', [NetworkController::class, 'rooms'])->name('rooms.index');
            Route::get('groups', [NetworkController::class, 'groups'])->name('groups.index');
            Route::post('groups/join', [NetworkController::class, 'join'])->name('groups.join');
            Route::delete('rooms/{room}/membership', [NetworkController::class, 'leave'])->name('rooms.leave');
            Route::get('directory', [NetworkController::class, 'directory'])->name('directory');
            Route::post('direct/{user}', [NetworkController::class, 'direct'])->name('direct');
            Route::get('rooms/{room}/messages', [NetworkController::class, 'messages'])->name('rooms.messages');
            Route::post('rooms/{room}/messages', [NetworkController::class, 'send'])->middleware('throttle:messages')->name('rooms.send');
            Route::post('rooms/{room}/read', [NetworkController::class, 'read'])->name('rooms.read');
            Route::patch('rooms/{room}/mute', [NetworkController::class, 'mute'])->name('rooms.mute');
            Route::get('search', [NetworkController::class, 'search'])->name('search');
            Route::post('messages/{message}/report', [NetworkController::class, 'report'])->name('messages.report');
            Route::post('blocks/{user}', [NetworkController::class, 'block'])->name('blocks.store');
            Route::delete('blocks/{user}', [NetworkController::class, 'block'])->name('blocks.destroy');
            Route::get('rtc-config', [NetworkController::class, 'rtcConfig'])->name('rtc-config');
        });

        // ── Administração / Empresas ──────────────────────────────────────
        Route::prefix('admin')->name('admin.')->group(function () {
            Route::get('dashboard', DashboardController::class)->name('dashboard');
            Route::get('pending', PendingWorkController::class)->name('pending');

            Route::get('companies', [CompanyController::class, 'index'])->name('companies.index');
            Route::post('companies', [CompanyController::class, 'store'])->name('companies.store');
            Route::get('companies/{company}', [CompanyController::class, 'show'])->name('companies.show');
            Route::put('companies/{company}', [CompanyController::class, 'update'])->name('companies.update');
            Route::post('companies/{company}/invite-code', [CompanyController::class, 'regenerateInvite'])->name('companies.invite-code');
            Route::get('companies/{company}/members', [CompanyMemberController::class, 'index'])->name('companies.members.index');
            Route::patch('companies/{company}/members/{member}', [CompanyMemberController::class, 'review'])->name('companies.members.review');
            Route::get('companies/{company}/fleet/live', FleetMonitorController::class)->name('companies.fleet.live');

            // Painel de operação da empresa
            Route::get('companies/{company}/operations/fleet', [CompanyOperationsController::class, 'fleet'])->name('companies.operations.fleet');
            Route::get('companies/{company}/operations/terminal-events', [CompanyOperationsController::class, 'terminalEvents'])->name('companies.operations.terminal-events');
            Route::get('companies/{company}/operations/trip-times', [CompanyOperationsController::class, 'tripTimes'])->name('companies.operations.trip-times');
            Route::get('companies/{company}/operations/occurrences', [CompanyOperationsController::class, 'occurrences'])->name('companies.operations.occurrences');
            Route::get('companies/{company}/conversations', [CompanyMessageController::class, 'index'])->name('companies.conversations.index');
            Route::get('companies/{company}/conversations/{conversation}/messages', [CompanyMessageController::class, 'messages'])->name('companies.conversations.messages');
            Route::post('companies/{company}/messages', [CompanyMessageController::class, 'send'])->middleware('throttle:messages')->name('companies.messages.send');
            Route::get('companies/{company}/alert-rules', [CompanyAlertRuleController::class, 'index'])->name('companies.alert-rules.index');
            Route::post('companies/{company}/alert-rules', [CompanyAlertRuleController::class, 'store'])->name('companies.alert-rules.store');
            Route::put('companies/{company}/alert-rules/{rule}', [CompanyAlertRuleController::class, 'update'])->name('companies.alert-rules.update');
            Route::delete('companies/{company}/alert-rules/{rule}', [CompanyAlertRuleController::class, 'destroy'])->name('companies.alert-rules.destroy');
            Route::get('companies/{company}/notifications', [CompanyAlertRuleController::class, 'notifications'])->name('companies.notifications.index');
            Route::post('companies/{company}/notifications/read', [CompanyAlertRuleController::class, 'markRead'])->name('companies.notifications.read');

            Route::get('vehicles', [VehicleController::class, 'index'])->name('vehicles.index');
            Route::post('vehicles', [VehicleController::class, 'store'])->name('vehicles.store');
            Route::put('vehicles/{vehicle}', [VehicleController::class, 'update'])->name('vehicles.update');
            Route::get('vehicles/{vehicle}/trackers', [TrackerDeviceController::class, 'index'])->name('vehicles.trackers.index');
            Route::post('vehicles/{vehicle}/trackers', [TrackerDeviceController::class, 'store'])->name('vehicles.trackers.store');
            Route::post('trackers/{tracker}/rotate', [TrackerDeviceController::class, 'rotate'])->name('trackers.rotate');
            Route::delete('trackers/{tracker}', [TrackerDeviceController::class, 'destroy'])->name('trackers.destroy');

            Route::get('lines', [TransitLineController::class, 'index'])->name('lines.index');
            Route::post('lines', [TransitLineController::class, 'store'])->name('lines.store');
            Route::get('lines/{line}', [TransitLineController::class, 'show'])->name('lines.show');
            Route::put('lines/{line}', [TransitLineController::class, 'update'])->name('lines.update');
            Route::post('lines/{line}/variants', [TransitLineController::class, 'storeVariant'])->name('lines.variants.store');
            Route::put('variants/{variant}', [TransitLineController::class, 'updateVariant'])->name('variants.update');
            Route::post('variants/{variant}/route', [TransitLineController::class, 'generateRoute'])->middleware('throttle:20,1')->name('variants.route.generate');

            Route::get('calendars', [ScheduleController::class, 'calendars'])->name('calendars.index');
            Route::get('variants/{variant}/schedules', [ScheduleController::class, 'index'])->name('variants.schedules.index');
            Route::put('variants/{variant}/schedules', [ScheduleController::class, 'replace'])->name('variants.schedules.replace');

            Route::post('stops', [BusStopController::class, 'store'])->name('stops.store');
            Route::get('stops', [DataManagementController::class, 'stops'])->name('stops.index');
            Route::put('stops/{stop}', [DataManagementController::class, 'updateStop'])->name('stops.update');
            Route::get('terminals', [DataManagementController::class, 'terminals'])->name('terminals.index');
            Route::post('terminals', [DataManagementController::class, 'storeTerminal'])->name('terminals.store');
            Route::put('terminals/{terminal}', [DataManagementController::class, 'updateTerminal'])->name('terminals.update');
            Route::get('holidays', [DataManagementController::class, 'holidays'])->name('holidays.index');
            Route::post('holidays', [DataManagementController::class, 'storeHoliday'])->name('holidays.store');
            Route::delete('holidays/{holiday}', [DataManagementController::class, 'destroyHoliday'])->name('holidays.destroy');
            Route::get('imports', [DataManagementController::class, 'imports'])->name('imports.index');
            Route::post('imports/gtfs', [DataManagementController::class, 'importGtfs'])->name('imports.gtfs');
            Route::put('radio', [RadioController::class, 'saveStation'])->name('radio.save');
            Route::get('radio/video', [RadioController::class, 'video'])->name('radio.video.show');
            Route::put('radio/video', [RadioController::class, 'saveVideo'])->name('radio.video.update');
            Route::get('radio/video-server', [RadioVideoController::class, 'show'])->name('radio.video_server.show');
            Route::post('radio/video-server/key', [RadioVideoController::class, 'rotate'])->name('radio.video_server.key.store');
            Route::delete('radio/video-server/key', [RadioVideoController::class, 'revoke'])->name('radio.video_server.key.destroy');
            Route::get('radio/audience', [RadioAudienceController::class, 'show'])->name('radio.audience.show');
            // Cultura da Quebrada — moderação, assessoria e planos
            Route::get('cultura/reports', [CulturaAdminController::class, 'reports'])->name('cultura.reports.index');
            Route::post('cultura/reports/{report}/resolve', [CulturaAdminController::class, 'resolve'])->name('cultura.reports.resolve');
            Route::post('cultura/restore/{type}/{id}', [CulturaAdminController::class, 'restore'])->whereIn('type', ['post', 'profile', 'group', 'show'])->whereNumber('id')->name('cultura.restore');
            Route::post('cultura/members/{userId}/ban', [CulturaAdminController::class, 'banMember'])->whereNumber('userId')->name('cultura.members.ban');
            Route::post('cultura/profiles/{profileId}/verify', [CulturaAdminController::class, 'verify'])->whereNumber('profileId')->name('cultura.profiles.verify');
            Route::get('cultura/profiles', [CulturaAdminController::class, 'profiles'])->name('cultura.profiles.index');
            Route::get('cultura/map', [CulturaAdminController::class, 'map'])->name('cultura.map');
            Route::get('cultura/profiles/{profileId}/credentials', [CulturaAdminController::class, 'credentials'])->whereNumber('profileId')->name('cultura.credentials.index');
            Route::post('cultura/credentials/{id}/verify', [CulturaAdminController::class, 'verifyCredential'])->whereNumber('id')->name('cultura.credentials.verify');
            Route::get('cultura/news/sources', [CulturaNewsAdminController::class, 'sources'])->name('cultura.news.sources.index');
            Route::post('cultura/news/sources', [CulturaNewsAdminController::class, 'store'])->middleware('throttle:10,1')->name('cultura.news.sources.store');
            Route::put('cultura/news/sources/{source}', [CulturaNewsAdminController::class, 'update'])->name('cultura.news.sources.update');
            Route::delete('cultura/news/sources/{source}', [CulturaNewsAdminController::class, 'destroy'])->name('cultura.news.sources.destroy');
            Route::post('cultura/news/sources/{source}/fetch', [CulturaNewsAdminController::class, 'fetchNow'])->middleware('throttle:10,1')->name('cultura.news.sources.fetch');
            Route::post('cultura/news/test', [CulturaNewsAdminController::class, 'test'])->middleware('throttle:20,1')->name('cultura.news.test');
            Route::get('cultura/news/items', [CulturaNewsAdminController::class, 'items'])->name('cultura.news.items.index');
            Route::post('cultura/news/items/{item}/hide', [CulturaNewsAdminController::class, 'hide'])->name('cultura.news.items.hide');
            Route::get('cultura/map.csv', [CulturaAdminController::class, 'mapCsv'])->name('cultura.map.csv');
            Route::get('cultura/advisories', [CulturaAdminController::class, 'advisories'])->name('cultura.advisories.index');
            Route::patch('cultura/advisories/{advisory}', [CulturaAdminController::class, 'updateAdvisory'])->name('cultura.advisories.update');
            Route::get('cultura/plans', [CulturaAdminController::class, 'plans'])->name('cultura.plans.index');
            Route::post('cultura/plans', [CulturaAdminController::class, 'savePlan'])->name('cultura.plans.store');
            Route::put('cultura/plans/{plan}', [CulturaAdminController::class, 'savePlan'])->name('cultura.plans.update');
            // Carangos da Quebrada — moderação
            Route::get('carangos/queue', [CarangosModerationController::class, 'queue'])->name('carangos.queue');
            Route::prefix('profissionais')->name('profissionais.')->controller(ProsAdminController::class)->group(function () {
                Route::get('overview', 'overview')->name('overview');
                Route::get('online', 'online')->name('online');
                Route::get('reports', 'reports')->name('reports.index');
                Route::post('reports/{id}/resolve', 'resolve')->whereNumber('id')->name('reports.resolve');
                Route::get('profiles', 'profiles')->name('profiles.index');
                Route::post('profiles/{id}/status', 'profileStatus')->whereNumber('id')->name('profiles.status');
                Route::post('profiles/{id}/plan', 'activatePlan')->whereNumber('id')->name('profiles.plan');
                Route::post('profiles/{id}/plan/cancel', 'cancelPlan')->whereNumber('id')->name('profiles.plan.cancel');
                Route::post('profiles/{id}/credits', 'credits')->whereNumber('id')->name('profiles.credits');
                Route::get('profiles/{id}/ledger', 'ledger')->whereNumber('id')->name('profiles.ledger');
                Route::post('reviews/{id}/visibility', 'reviewVisibility')->whereNumber('id')->name('reviews.visibility');
                Route::get('verifications', 'verifications')->name('verifications.index');
                Route::get('credentials', 'credentials')->name('credentials.index');
                Route::post('credentials/{id}/verify', 'verifyCredential')->whereNumber('id')->name('credentials.verify');
                Route::post('verifications', 'decide')->name('verifications.decide');
                Route::get('verification-files/{id}', 'verificationFile')->whereNumber('id')->name('verification-files.show');
                Route::get('categories', 'categories')->name('categories.index');
                Route::post('categories', 'saveCategory')->name('categories.store');
                Route::put('categories/{id}', 'saveCategory')->whereNumber('id')->name('categories.update');
                Route::get('settings', 'settings')->name('settings');
                Route::put('settings', 'saveSettings')->name('settings.save');
                Route::get('plans', 'plans')->name('plans.index');
                Route::post('plans', 'savePlan')->name('plans.store');
                Route::put('plans/{id}', 'savePlan')->whereNumber('id')->name('plans.update');
                Route::post('packages', 'savePackage')->name('packages.store');
                Route::put('packages/{id}', 'savePackage')->whereNumber('id')->name('packages.update');
                Route::get('sponsorships', 'sponsorships')->name('sponsorships.index');
                Route::post('sponsorships', 'saveSponsorship')->name('sponsorships.store');
                Route::put('sponsorships/{id}', 'saveSponsorship')->whereNumber('id')->name('sponsorships.update');
            });
            Route::post('carangos/listings/{listing}/decide', [CarangosModerationController::class, 'decide'])->name('carangos.listings.decide');
            Route::get('carangos/reports', [CarangosModerationController::class, 'reports'])->name('carangos.reports.index');
            Route::post('carangos/reports/{report}/resolve', [CarangosModerationController::class, 'resolveReport'])->name('carangos.reports.resolve');
            Route::get('carangos/dealers', [CarangosModerationController::class, 'dealers'])->name('carangos.dealers.index');
            Route::patch('carangos/advertisers/{userId}', [CarangosModerationController::class, 'advertiser'])->whereNumber('userId')->name('carangos.advertisers.update');
            Route::get('carangos/events', [CarangosModerationController::class, 'events'])->name('carangos.events.index');
            Route::post('carangos/events/{event}/decide', [CarangosModerationController::class, 'decideEvent'])->name('carangos.events.decide');
            Route::get('carangos/event-reports', [CarangosModerationController::class, 'eventReports'])->name('carangos.event-reports.index');
            Route::post('carangos/event-reports/{report}/resolve', [CarangosModerationController::class, 'resolveEventReport'])->name('carangos.event-reports.resolve');
            // Gambiras da Quebrada — moderação
            Route::get('gambiras/queue', [GambirasModerationController::class, 'queue'])->name('gambiras.queue');
            Route::post('gambiras/listings/{listing}/decide', [GambirasModerationController::class, 'decide'])->name('gambiras.listings.decide');
            Route::get('gambiras/reports', [GambirasModerationController::class, 'reports'])->name('gambiras.reports.index');
            Route::post('gambiras/reports/{report}/resolve', [GambirasModerationController::class, 'resolveReport'])->name('gambiras.reports.resolve');
            Route::post('gambiras/users/{userId}/ban', [GambirasModerationController::class, 'ban'])->whereNumber('userId')->name('gambiras.users.ban');
            // Imóveis da Quebrada — moderação
            Route::get('imoveis/listings', [RealEstateModerationController::class, 'index'])->name('imoveis.listings.index');
            Route::post('imoveis/listings/{property}/decide', [RealEstateModerationController::class, 'decide'])->name('imoveis.listings.decide');
            Route::get('imoveis/reports', [RealEstateModerationController::class, 'reports'])->name('imoveis.reports.index');
            Route::post('imoveis/reports/{report}/resolve', [RealEstateModerationController::class, 'resolveReport'])->name('imoveis.reports.resolve');
            Route::patch('imoveis/advertisers/{userId}', [RealEstateModerationController::class, 'advertiser'])->whereNumber('userId')->name('imoveis.advertisers.update');
            // Denúncias do Messenger (moderação)
            Route::get('messenger/reports', [MessengerModerationController::class, 'index'])->name('messenger.reports.index');
            Route::post('messenger/reports/{report}/resolve', [MessengerModerationController::class, 'resolve'])->name('messenger.reports.resolve');
            Route::post('messenger/users/{userId}/unban', [MessengerModerationController::class, 'unban'])->whereNumber('userId')->name('messenger.users.unban');
            // Chaves do Google: login e mapas (superadmin)
            Route::get('google', [GoogleSettingsController::class, 'show'])->name('google.show');
            Route::put('google', [GoogleSettingsController::class, 'update'])->middleware('throttle:20,1')->name('google.update');
            // Análise antes de ir ao ar, por setor (superadmin)
            Route::get('moderacao-previa', [ModerationSettingsController::class, 'show'])->name('moderation-settings.show');
            Route::put('moderacao-previa', [ModerationSettingsController::class, 'update'])->middleware('throttle:20,1')->name('moderation-settings.update');
            // Logo do site central (superadmin)
            Route::get('brand', [BrandSettingsController::class, 'show'])->name('brand.show');
            Route::post('brand', [BrandSettingsController::class, 'update'])->middleware('throttle:20,1')->name('brand.update');
            Route::delete('brand/logo', [BrandSettingsController::class, 'destroyLogo'])->middleware('throttle:20,1')->name('brand.logo.destroy');
            // Vídeos da página de apresentação do site central (superadmin, ADR-106)
            Route::get('apresentacao', [PresentationVideosController::class, 'show'])->name('presentation.show');
            Route::put('apresentacao', [PresentationVideosController::class, 'update'])->middleware('throttle:60,1')->name('presentation.update');
            // Integrações de marketing: Google, Microsoft, Meta, TikTok e outras redes (superadmin, ADR-089)
            Route::get('marketing', [MarketingSettingsController::class, 'show'])->name('marketing.show');
            Route::put('marketing', [MarketingSettingsController::class, 'update'])->middleware('throttle:20,1')->name('marketing.update');
            Route::post('marketing/test/{provider}', [MarketingSettingsController::class, 'test'])->where('provider', '[a-z]+')->middleware('throttle:10,1')->name('marketing.test');
            // Saúde do Sistema (superadmin)
            Route::prefix('system-health')->name('system-health.')->controller(SystemHealthController::class)->group(function () {
                Route::get('/', 'overview')->name('overview');
                Route::get('history', 'history')->name('history');
                Route::get('events', 'events')->name('events');
                Route::get('database', 'database')->name('database');
                Route::post('database/run', 'databaseRun')->middleware('throttle:6,1')->name('database.run');
                Route::get('logs/files', 'logFiles')->name('logs.files');
                Route::get('logs', 'logs')->name('logs');
                Route::get('failed-jobs', 'failedJobs')->name('failed-jobs.index');
                Route::post('failed-jobs/{uuid}/retry', 'retryJob')->whereUuid('uuid')->name('failed-jobs.retry');
                Route::delete('failed-jobs/{uuid}', 'forgetJob')->whereUuid('uuid')->name('failed-jobs.forget');
            });
            Route::get('radio/audience/live', [RadioAudienceController::class, 'live'])->name('radio.audience.live');
            Route::post('radio/programs', [RadioController::class, 'storeProgram'])->name('radio.programs.store');
            Route::delete('radio/programs/{program}', [RadioController::class, 'destroyProgram'])->name('radio.programs.destroy');
            // Motor AzuraCast
            // Rádios por cidade (uma estação por município do IBGE)
            Route::get('radio/stations', [RadioStationsController::class, 'index'])->name('radio.stations.index');
            Route::post('radio/stations', [RadioStationsController::class, 'store'])->name('radio.stations.store');
            Route::put('radio/stations/{station}', [RadioStationsController::class, 'update'])->name('radio.stations.update');
            Route::put('radio/stations/{station}/default', [RadioStationsController::class, 'makeDefault'])->name('radio.stations.default');
            Route::delete('radio/stations/{station}', [RadioStationsController::class, 'destroy'])->name('radio.stations.destroy');
            Route::post('radio/stations/{station}/azuracast/list', [RadioStationsController::class, 'azuracastStations'])->name('radio.stations.azuracast.index');
            Route::post('radio/stations/{station}/azuracast', [RadioStationsController::class, 'provision'])->name('radio.stations.azuracast.provision');
            Route::prefix('radio/azuracast')->name('radio.azuracast.')->group(function () {
                Route::get('/', [RadioAzuraCastController::class, 'show'])->name('show');
                Route::put('/', [RadioAzuraCastController::class, 'update'])->name('update');
                Route::get('overview', [RadioAzuraCastController::class, 'overview'])->name('overview');
                Route::post('control', [RadioAzuraCastController::class, 'control'])->name('control');
                Route::get('status', [RadioAzuraCastController::class, 'status'])->name('status');
                Route::post('frontend', [RadioAzuraCastController::class, 'frontend'])->name('frontend');
                Route::get('profile', [RadioAzuraCastController::class, 'profile'])->name('profile.show');
                Route::put('profile', [RadioAzuraCastController::class, 'updateProfile'])->name('profile.update');
                Route::get('playlists', [RadioAzuraCastController::class, 'playlists'])->name('playlists.index');
                Route::post('playlists', [RadioAzuraCastController::class, 'storePlaylist'])->name('playlists.store');
                Route::put('playlists/{playlist}', [RadioAzuraCastController::class, 'updatePlaylist'])->whereNumber('playlist')->name('playlists.update');
                Route::put('playlists/{playlist}/toggle', [RadioAzuraCastController::class, 'togglePlaylist'])->whereNumber('playlist')->name('playlists.toggle');
                Route::delete('playlists/{playlist}', [RadioAzuraCastController::class, 'destroyPlaylist'])->whereNumber('playlist')->name('playlists.destroy');
                Route::get('streamers', [RadioAzuraCastController::class, 'streamers'])->name('streamers.index');
                Route::post('streamers', [RadioAzuraCastController::class, 'storeStreamer'])->name('streamers.store');
                Route::put('streamers/{streamer}', [RadioAzuraCastController::class, 'updateStreamer'])->whereNumber('streamer')->name('streamers.update');
                Route::delete('streamers/{streamer}', [RadioAzuraCastController::class, 'destroyStreamer'])->whereNumber('streamer')->name('streamers.destroy');
                Route::get('files', [RadioAzuraCastController::class, 'files'])->name('files.index');
                Route::post('files', [RadioAzuraCastController::class, 'upload'])->name('files.upload');
                // Fase 2: playlists, biblioteca, fila e saídas de áudio
                Route::post('playlists/{playlist}/clone', [RadioLibraryController::class, 'clonePlaylist'])->whereNumber('playlist')->name('playlists.clone');
                Route::put('playlists/{playlist}/reshuffle', [RadioLibraryController::class, 'reshufflePlaylist'])->whereNumber('playlist')->name('playlists.reshuffle');
                Route::delete('playlists/{playlist}/empty', [RadioLibraryController::class, 'emptyPlaylist'])->whereNumber('playlist')->name('playlists.empty');
                Route::get('playlists/{playlist}/queue', [RadioLibraryController::class, 'playlistQueue'])->whereNumber('playlist')->name('playlists.queue');
                Route::get('queue', [RadioLibraryController::class, 'queue'])->name('queue.index');
                Route::delete('queue/{item}', [RadioLibraryController::class, 'destroyQueueItem'])->whereNumber('item')->name('queue.destroy');
                Route::get('files/{file}', [RadioLibraryController::class, 'file'])->whereNumber('file')->name('files.show');
                Route::put('files/{file}', [RadioLibraryController::class, 'updateFile'])->whereNumber('file')->name('files.update');
                Route::delete('files/{file}', [RadioLibraryController::class, 'destroyFile'])->whereNumber('file')->name('files.destroy');
                Route::put('files-batch', [RadioLibraryController::class, 'batch'])->name('files.batch');
                Route::post('folders', [RadioLibraryController::class, 'mkdir'])->name('folders.store');
                Route::put('files-rename', [RadioLibraryController::class, 'rename'])->name('files.rename');
                Route::get('outputs/{kind}', [RadioLibraryController::class, 'outputs'])->whereIn('kind', ['mounts', 'remotes', 'hls'])->name('outputs.index');
                Route::post('outputs/{kind}', [RadioLibraryController::class, 'saveOutput'])->whereIn('kind', ['mounts', 'remotes', 'hls'])->name('outputs.store');
                Route::put('outputs/{kind}/{id}', [RadioLibraryController::class, 'saveOutput'])->whereIn('kind', ['mounts', 'remotes', 'hls'])->whereNumber('id')->name('outputs.update');
                Route::delete('outputs/{kind}/{id}', [RadioLibraryController::class, 'destroyOutput'])->whereIn('kind', ['mounts', 'remotes', 'hls'])->whereNumber('id')->name('outputs.destroy');
                // Fase 3: relatórios, logs, webhooks, podcasts, SFTP e gravações
                Route::get('reports/history', [RadioReportsController::class, 'history'])->name('reports.history');
                Route::get('reports/listeners', [RadioReportsController::class, 'listeners'])->name('reports.listeners');
                Route::get('reports/overview/{report}', [RadioReportsController::class, 'overview'])->name('reports.overview');
                Route::get('reports/requests', [RadioReportsController::class, 'requests'])->name('reports.requests.index');
                Route::delete('reports/requests/{id}', [RadioReportsController::class, 'destroyRequest'])->whereNumber('id')->name('reports.requests.destroy');
                Route::post('reports/requests/clear', [RadioReportsController::class, 'clearRequests'])->name('reports.requests.clear');
                Route::get('logs', [RadioReportsController::class, 'logs'])->name('logs.index');
                Route::get('logs/{key}', [RadioReportsController::class, 'log'])->name('logs.show');
                Route::get('webhooks', [RadioServicesController::class, 'webhooks'])->name('webhooks.index');
                Route::post('webhooks', [RadioServicesController::class, 'saveWebhook'])->name('webhooks.store');
                Route::put('webhooks/{id}', [RadioServicesController::class, 'saveWebhook'])->whereNumber('id')->name('webhooks.update');
                Route::put('webhooks/{id}/{action}', [RadioServicesController::class, 'webhookAction'])->whereNumber('id')->whereIn('action', ['toggle', 'test'])->name('webhooks.action');
                Route::delete('webhooks/{id}', [RadioServicesController::class, 'destroyWebhook'])->whereNumber('id')->name('webhooks.destroy');
                Route::get('podcasts', [RadioServicesController::class, 'podcasts'])->name('podcasts.index');
                Route::post('podcasts', [RadioServicesController::class, 'savePodcast'])->name('podcasts.store');
                Route::put('podcasts/{id}', [RadioServicesController::class, 'savePodcast'])->name('podcasts.update');
                Route::delete('podcasts/{id}', [RadioServicesController::class, 'destroyPodcast'])->name('podcasts.destroy');
                Route::get('podcasts/{id}/episodes', [RadioServicesController::class, 'episodes'])->name('podcasts.episodes.index');
                Route::delete('podcasts/{id}/episodes/{episode}', [RadioServicesController::class, 'destroyEpisode'])->name('podcasts.episodes.destroy');
                Route::get('sftp-users', [RadioServicesController::class, 'sftpUsers'])->name('sftp.index');
                Route::post('sftp-users', [RadioServicesController::class, 'saveSftpUser'])->name('sftp.store');
                Route::put('sftp-users/{id}', [RadioServicesController::class, 'saveSftpUser'])->whereNumber('id')->name('sftp.update');
                Route::delete('sftp-users/{id}', [RadioServicesController::class, 'destroySftpUser'])->whereNumber('id')->name('sftp.destroy');
                Route::get('broadcasts', [RadioServicesController::class, 'broadcasts'])->name('broadcasts.index');
                Route::get('broadcasts/{streamer}/{broadcast}/download', [RadioServicesController::class, 'downloadBroadcast'])->whereNumber(['streamer', 'broadcast'])->name('broadcasts.download');
                Route::delete('broadcasts/{streamer}/{broadcast}', [RadioServicesController::class, 'destroyBroadcast'])->whereNumber(['streamer', 'broadcast'])->name('broadcasts.destroy');
            });
            // Reuniões da redação (Google Meet via Google Agenda)
            Route::prefix('meetings')->name('meetings.')->group(function () {
                Route::get('/', [MeetingController::class, 'index'])->name('index');
                Route::get('soon', [MeetingController::class, 'soon'])->name('soon');
                Route::get('people', [MeetingController::class, 'people'])->name('people');
                Route::get('google', [MeetingController::class, 'google'])->name('google');
                Route::post('google/connect', [MeetingController::class, 'connectGoogle'])->name('google.connect');
                Route::delete('google', [MeetingController::class, 'disconnectGoogle'])->name('google.disconnect');
                Route::post('/', [MeetingController::class, 'store'])->middleware('throttle:meetings')->name('store');
                Route::get('{meeting}', [MeetingController::class, 'show'])->whereNumber('meeting')->name('show');
                Route::put('{meeting}', [MeetingController::class, 'update'])->whereNumber('meeting')->middleware('throttle:meetings')->name('update');
                Route::post('{meeting}/cancel', [MeetingController::class, 'cancel'])->whereNumber('meeting')->name('cancel');
                Route::post('{meeting}/respond', [MeetingController::class, 'respond'])->whereNumber('meeting')->name('respond');
                Route::post('{meeting}/join', [MeetingController::class, 'join'])->whereNumber('meeting')->name('join');
                Route::put('{meeting}/notes', [MeetingController::class, 'notes'])->whereNumber('meeting')->name('notes');
                Route::post('{meeting}/summary', [MeetingController::class, 'summary'])->whereNumber('meeting')->middleware('throttle:ai')->name('summary');
                Route::post('{meeting}/tasks', [MeetingController::class, 'storeTask'])->whereNumber('meeting')->name('tasks.store');
                Route::patch('tasks/{task}', [MeetingController::class, 'updateTask'])->whereNumber('task')->name('tasks.update');
                Route::delete('tasks/{task}', [MeetingController::class, 'destroyTask'])->whereNumber('task')->name('tasks.destroy');
            });
            // Assistente Gemini da redação
            Route::prefix('ai')->name('ai.')->group(function () {
                Route::get('status', [NewsAiController::class, 'status'])->name('status');
                Route::post('google/connect', [NewsAiController::class, 'connectGoogle'])->name('google.connect');
                Route::put('api-key', [NewsAiController::class, 'saveApiKey'])->name('api-key');
                Route::delete('credentials', [NewsAiController::class, 'disconnect'])->name('credentials.destroy');
                Route::middleware('throttle:ai')->group(function () {
                    Route::post('research', [NewsAiController::class, 'research'])->name('research');
                    Route::post('draft', [NewsAiController::class, 'draft'])->name('draft');
                    Route::post('headlines', [NewsAiController::class, 'headlines'])->name('headlines');
                    Route::post('review', [NewsAiController::class, 'review'])->name('review');
                    Route::post('factcheck', [NewsAiController::class, 'factcheck'])->name('factcheck');
                });
            });
            // Redação do portal de notícias
            Route::prefix('news')->name('news.')->group(function () {
                Route::get('articles', [NewsAdminController::class, 'index'])->name('articles.index');
                Route::post('articles', [NewsAdminController::class, 'store'])->name('articles.store');
                Route::get('articles/{article}', [NewsAdminController::class, 'show'])->whereNumber('article')->name('articles.show');
                Route::put('articles/{article}', [NewsAdminController::class, 'update'])->whereNumber('article')->name('articles.update');
                Route::delete('articles/{article}', [NewsAdminController::class, 'destroy'])->whereNumber('article')->name('articles.destroy');
                Route::post('articles/{article}/submit', [NewsAdminController::class, 'submit'])->whereNumber('article')->name('articles.submit');
                Route::post('articles/{article}/publish', [NewsAdminController::class, 'publish'])->whereNumber('article')->name('articles.publish');
                Route::post('articles/{article}/unpublish', [NewsAdminController::class, 'unpublish'])->whereNumber('article')->name('articles.unpublish');
                Route::post('articles/{article}/cover', [NewsAdminController::class, 'cover'])->whereNumber('article')->name('articles.cover');
                Route::post('images', [NewsAdminController::class, 'image'])->name('images.store');
                Route::get('categories', [NewsAdminController::class, 'categories'])->name('categories.index');
                Route::post('categories', [NewsAdminController::class, 'storeCategory'])->name('categories.store');
                Route::put('categories/{category}', [NewsAdminController::class, 'updateCategory'])->name('categories.update');
                Route::get('tips', [NewsAdminController::class, 'tips'])->name('tips.index');
                Route::patch('tips/{tip}', [NewsAdminController::class, 'updateTip'])->whereNumber('tip')->name('tips.update');
            });
            // Salas de bate-papo da rádio
            Route::get('radio/chat-rooms', [RadioChatController::class, 'adminRooms'])->name('radio.chat-rooms.index');
            Route::post('radio/chat-rooms', [RadioChatController::class, 'storeRoom'])->name('radio.chat-rooms.store');
            Route::put('radio/chat-rooms/{room}', [RadioChatController::class, 'updateRoom'])->name('radio.chat-rooms.update');
            Route::delete('radio/chat-rooms/{room}', [RadioChatController::class, 'destroyRoom'])->name('radio.chat-rooms.destroy');
            Route::put('variants/{variant}/stops', [BusStopController::class, 'sync'])->name('variants.stops.sync');

            Route::prefix('commercial')->name('commercial.')->group(function () {
                Route::get('summary', [CommercialAdminController::class, 'summary'])->name('summary');
                Route::get('plans', [CommercialAdminController::class, 'plans'])->name('plans.index');
                Route::post('plans', [CommercialAdminController::class, 'savePlan'])->name('plans.store');
                Route::put('plans/{planId}', [CommercialAdminController::class, 'savePlan'])->whereNumber('planId')->name('plans.update');
                Route::put('placements/{key}', [CommercialAdminController::class, 'savePlacement'])->name('placements.update');
                Route::get('advertisers', [CommercialAdminController::class, 'advertisers'])->name('advertisers.index');
                Route::patch('advertisers/{advertiser}', [CommercialAdminController::class, 'reviewAdvertiser'])->name('advertisers.review');
                Route::get('campaigns', [CommercialAdminController::class, 'campaigns'])->name('campaigns.index');
                Route::patch('campaigns/{campaign}', [CommercialAdminController::class, 'reviewCampaign'])->name('campaigns.review');
                Route::get('invoices', [CommercialAdminController::class, 'invoices'])->name('invoices.index');
                Route::post('payments/{payment}/simulate', [CommercialAdminController::class, 'simulatePayment'])->name('payments.simulate');
            });
            Route::get('marketplace', [MarketplaceController::class, 'config'])->name('marketplace.show');
            Route::put('marketplace', [MarketplaceController::class, 'config'])->name('marketplace.update');
            Route::get('chat-reports', [ChatModerationController::class, 'index'])->name('chat-reports.index');
            Route::patch('chat-reports/{report}', [ChatModerationController::class, 'update'])->name('chat-reports.update');
            Route::get('occurrences', [OccurrenceModerationController::class, 'index'])->name('occurrences.index');
            Route::patch('occurrences/{occurrence}', [OccurrenceModerationController::class, 'update'])->name('occurrences.update');
        });
    });
});
