<?php

namespace App\Providers;

use App\Domains\Administration\Services\IntegrationSettings;
use App\Domains\Company\Models\Company;
use App\Domains\Fleet\Models\Vehicle;
use App\Domains\Identity\Models\User;
use App\Domains\Tracking\Contracts\LivePositionStore;
use App\Domains\Tracking\Services\PositionValidator;
use App\Domains\Tracking\Stores\MemoryLivePositionStore;
use App\Domains\Tracking\Stores\RedisLivePositionStore;
use App\Domains\Transit\Models\TransitLine;
use App\Integrations\Marketing\HttpServerEventsClient;
use App\Integrations\Marketing\ServerEventsClient;
use App\Integrations\Payments\AsaasPaymentGateway;
use App\Integrations\Payments\PaymentGateway;
use App\Integrations\Payments\SandboxPaymentGateway;
use App\Integrations\Payments\UnconfiguredPaymentGateway;
use App\Integrations\Push\NullPushSender;
use App\Integrations\Push\PushSender;
use App\Integrations\Push\WebPushSender;
use App\Integrations\Tv\BunnyVideoHost;
use App\Integrations\Tv\HttpStreamProbe;
use App\Integrations\Tv\StreamProbe;
use App\Integrations\Tv\VideoHost;
use App\Integrations\WhatsApp\MetaCloudWhatsApp;
use App\Integrations\WhatsApp\UnconfiguredWhatsApp;
use App\Integrations\WhatsApp\WhatsAppGateway;
use App\Policies\CompanyPolicy;
use App\Policies\TransitLinePolicy;
use App\Policies\VehiclePolicy;
use App\Support\Security\VirusScanner;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\ServiceProvider;
use Minishlink\WebPush\WebPush;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ServerEventsClient::class, HttpServerEventsClient::class);
        $this->app->bind(StreamProbe::class, HttpStreamProbe::class);
        $this->app->bind(VideoHost::class, BunnyVideoHost::class);

        $this->app->singleton(LivePositionStore::class, function () {
            return config('onibus.tracking.live_store') === 'memory'
                ? new MemoryLivePositionStore
                : new RedisLivePositionStore(Redis::connection());
        });

        $this->app->singleton(PushSender::class, function () {
            $vapid = config('services.webpush');

            return ! empty($vapid['public_key']) && ! empty($vapid['private_key']) && class_exists(WebPush::class)
                ? new WebPushSender(['subject' => $vapid['subject'], 'publicKey' => $vapid['public_key'], 'privateKey' => $vapid['private_key']])
                : new NullPushSender;
        });

        // Provedor de pagamento: Asaas se configurado; sandbox só fora de produção; senão, recusa cobranças
        $this->app->singleton(PaymentGateway::class, function () {
            $asaas = config('services.asaas');
            if (config('services.payments.provider') === 'asaas' && ! empty($asaas['api_key'])) {
                return new AsaasPaymentGateway($asaas);
            }

            return app()->isProduction() ? new UnconfiguredPaymentGateway : new SandboxPaymentGateway;
        });

        // Antivírus de anexos (ADR-071): desligado sem CLAMAV_ADDRESS
        $this->app->singleton(VirusScanner::class, fn () => new VirusScanner(
            (string) config('onibus.antivirus.address', ''), (float) config('onibus.antivirus.timeout', 15)));

        // WhatsApp (ADR-069/071): Cloud API da Meta só com provedor escolhido e credenciais; senão, não envia nada
        $this->app->singleton(WhatsAppGateway::class, function () {
            $wa = (array) config('services.whatsapp');
            $meta = new MetaCloudWhatsApp((array) ($wa['meta'] ?? []));

            return ($wa['provider'] ?? '') === 'meta_cloud' && $meta->configured() ? $meta : new UnconfiguredWhatsApp;
        });

        $this->app->singleton(PositionValidator::class, fn () => new PositionValidator(
            config('onibus.tracking'),
        ));
    }

    public function boot(): void
    {
        // Chaves do Google salvas no painel (superadmin) valem por cima do .env; nos workers, reaplica antes de cada job
        IntegrationSettings::apply();
        Queue::before(fn () => IntegrationSettings::apply());

        // Busca de texto sem diferenciar maiúsculas nem acentos ("sao paulo" acha "São Paulo").
        // PostgreSQL: unaccent(coluna) ILIKE unaccent(?) (extensão criada na migração 000046).
        // Outros bancos (SQLite dos testes): LIKE comum.
        QueryBuilder::macro('whereLikeText', function (string $column, string $value, string $boolean = 'and') {
            /** @var QueryBuilder $this */
            if ($this->getConnection()->getDriverName() === 'pgsql') {
                return $this->whereRaw('unaccent('.$this->getGrammar()->wrap($column).'::text) ILIKE unaccent(?)', [$value], $boolean);
            }

            return $this->where($column, 'like', $value, $boolean);
        });
        // Ordem decrescente com vazios no fim (como no MySQL); no PostgreSQL NULL viria primeiro.
        QueryBuilder::macro('orderByDescNullsLast', function (string $column) {
            /** @var QueryBuilder $this */
            if ($this->getConnection()->getDriverName() === 'pgsql') {
                return $this->orderByRaw($this->getGrammar()->wrap($column).' DESC NULLS LAST');
            }

            return $this->orderByDesc($column);
        });
        QueryBuilder::macro('orWhereLikeText', function (string $column, string $value) {
            /** @var QueryBuilder $this */
            return $this->whereLikeText($column, $value, 'or');
        });

        Gate::policy(Company::class, CompanyPolicy::class);
        Gate::policy(Vehicle::class, VehiclePolicy::class);
        Gate::policy(TransitLine::class, TransitLinePolicy::class);

        Gate::define('view-admin-dashboard', fn (User $user) => $user->hasPermission('dashboard.view'));

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));

        // Ingestão de GPS: no máximo ~1 lote a cada 2s por usuário
        RateLimiter::for('tracking', fn (Request $request) => Limit::perMinute(30)->by('trk:'.($request->user()?->id ?: $request->ip())));

        // Rastreador físico: limite por aparelho (id no prefixo do token), não por IP (podem compartilhar APN/NAT)
        RateLimiter::for('trackers', fn (Request $request) => Limit::perMinute(60)->by('trkdev:'.(preg_match('/^odqt_(\d+)\./', (string) $request->bearerToken(), $m) ? $m[1] : $request->ip())));

        // Reuniões: criar/alterar no Google Agenda (20 por hora por pessoa)
        RateLimiter::for('meetings', fn (Request $request) => Limit::perHour(20)->by('meet:'.($request->user()?->id ?: $request->ip())));

        // Assistente Gemini: no máximo 10 pedidos por minuto por jornalista (há também o limite diário)
        RateLimiter::for('ai', fn (Request $request) => Limit::perMinute(10)->by('ai:'.($request->user()?->id ?: $request->ip())));

        // Portal de notícias
        RateLimiter::for('news-public', fn (Request $request) => Limit::perMinute(180)->by('npub:'.$request->ip()));
        RateLimiter::for('news-tips', fn (Request $request) => Limit::perHour(5)->by('ntip:'.($request->user()?->id ?: $request->ip())));

        // Site da rádio
        RateLimiter::for('radio-public', fn (Request $request) => Limit::perMinute(120)->by('rpub:'.$request->ip()));
        // Início/batida/fim de audição: um ouvinte manda ~1 por minuto; folga para várias abas e NAT
        RateLimiter::for('imoveis-public', fn (Request $request) => Limit::perMinute(120)->by('imv:'.$request->ip()));
        RateLimiter::for('imoveis-upload', fn (Request $request) => Limit::perMinute(40)->by('imvup:'.($request->user()?->id ?: $request->ip())));
        RateLimiter::for('messenger', fn (Request $request) => Limit::perMinute(180)->by('msgr:'.($request->user()?->id ?: $request->ip())));
        RateLimiter::for('whatsapp-crm', fn (Request $request) => Limit::perMinute(120)->by('wacrm:'.$request->ip()));
        RateLimiter::for('health-agent', fn (Request $request) => Limit::perMinute(10)->by('hagent:'.$request->ip()));
        RateLimiter::for('radio-listen', fn (Request $request) => Limit::perMinute(60)->by('rlis:'.$request->ip()));
        RateLimiter::for('radio-chat', fn (Request $request) => Limit::perMinute(20)->by('rchat:'.($request->user()?->id ?: $request->ip())));
        // Pedidos de música: todos saem do IP deste servidor para o AzuraCast, então o limite é por pessoa
        RateLimiter::for('radio-requests', fn (Request $request) => Limit::perHour(4)->by('rreq:'.($request->user()?->id ?: $request->ip())));

        RateLimiter::for('stops', fn (Request $request) => Limit::perMinute(6)->by('stop:'.$request->ip()));
        RateLimiter::for('occurrences', fn (Request $request) => Limit::perMinute(10)->by('occ:'.($request->user()?->id ?: $request->ip())));

        RateLimiter::for('messages', fn (Request $request) => Limit::perMinute(30)->by('msg:'.($request->user()?->id ?: $request->ip())));

        RateLimiter::for('alerts', fn (Request $request) => Limit::perMinute(20)->by('alr:'.$request->ip()));

        RateLimiter::for('ads', fn (Request $request) => Limit::perMinute(120)->by('ads:'.$request->ip()));

        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
    }
}
