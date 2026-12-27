<?php

namespace Tests\Feature;

use App\Domains\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Auditoria de rotas (docs/AUDITORIA.md): chama todas as rotas de /api/v1 como visitante, usuário comum e
 * superadministrador, com corpo vazio e ids que não existem. Nenhuma pode responder 500: o esperado é 401/403/404/422
 * (ou 503 quando a integração externa está desligada). Pega método inexistente, chamada estática errada, tipo de
 * parâmetro incompatível e outros erros que só aparecem quando a rota é chamada.
 */
class RouteSmokeTest extends TestCase
{
    use RefreshDatabase;

    private const NAME_PATTERN = '/^api\.v1\.[a-z0-9_-]+(\.[a-z0-9_-]+)+$/';

    /** Rotas da API sem nome próprio por vir de pacote. */
    private const UNNAMED_ALLOWED = ['api/v1/broadcasting/auth'];

    public function test_every_api_route_is_named_by_convention_and_points_to_existing_method(): void
    {
        $errors = [];
        $names = [];
        foreach ($this->apiRoutes() as $r) {
            $name = $r->getName();
            if ($name === null) {
                if (! in_array($r->uri(), self::UNNAMED_ALLOWED, true)) {
                    $errors[] = "sem nome: {$r->uri()}";
                }

                continue;
            }
            if ($name !== 'api.v1.health' && $name !== 'api.v1.config' && ! preg_match(self::NAME_PATTERN, $name)) {
                $errors[] = "nome fora do padrão api.v1.<area>.<recurso>.<ação>: {$name}";
            }
            if (isset($names[$name])) {
                $errors[] = "nome repetido: {$name}";
            }
            $names[$name] = true;
            $action = $r->getActionName();
            if (str_contains($action, '@')) {
                [$class, $method] = explode('@', $action);
                if (! method_exists($class, $method)) {
                    $errors[] = "método inexistente: {$action} ({$r->uri()})";
                }
            }
        }

        $this->assertSame([], $errors, implode("\n", $errors));
    }

    public function test_no_api_route_answers_500_to_empty_or_unknown_input(): void
    {
        $this->seedBase();
        Http::fake(['*' => Http::response(['error' => 'down'], 503)]);
        Mail::fake();
        Notification::fake();
        Storage::fake('local');
        Storage::fake('public');
        $this->withoutMiddleware([ThrottleRequests::class, ThrottleRequestsWithRedis::class]);

        $actors = ['visitante' => null, 'usuário' => User::factory()->create(), 'superadmin' => User::factory()->withRole('super_admin')->create()];
        $level = DB::transactionLevel();
        $failures = [];
        foreach ($this->apiRoutes() as $r) {
            if (in_array($r->uri(), self::UNNAMED_ALLOWED, true)) {
                continue;
            }
            $path = '/'.preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => $this->sampleParam($r->wheres[$m[1]] ?? null), $r->uri());
            foreach (array_diff($r->methods(), ['HEAD']) as $method) {
                foreach ($actors as $who => $user) {
                    $this->app['auth']->forgetGuards();
                    if ($user) {
                        Sanctum::actingAs($user);
                    }
                    // Um savepoint por pedido: no PostgreSQL um erro de SQL aborta a transação do teste e derrubaria as rotas seguintes
                    DB::beginTransaction();
                    try {
                        $status = $this->json($method, $path, [])->baseResponse->getStatusCode();
                    } catch (\Throwable $e) {
                        $failures[] = "{$who} {$method} {$path}: ".get_class($e).': '.mb_substr($e->getMessage(), 0, 200);

                        continue;
                    } finally {
                        while (DB::transactionLevel() > $level) {
                            DB::rollBack();
                        }
                    }
                    if ($status >= 500 && $status !== 503) {
                        $failures[] = "{$who} {$method} {$path}: HTTP {$status}";
                    }
                }
            }
        }

        $this->assertSame([], $failures, implode("\n", $failures));
    }

    /** Id que não existe em tipo nenhum (texto, número maior que um bigint) e campo com lista ou byte nulo: 4xx, nunca 500. */
    public function test_malformed_ids_and_input_never_answer_500(): void
    {
        $this->seedBase();
        Http::fake(['*' => Http::response(['error' => 'down'], 503)]);
        Mail::fake();
        Notification::fake();
        Storage::fake('local');
        Storage::fake('public');
        $this->withoutMiddleware([ThrottleRequests::class, ThrottleRequestsWithRedis::class]);
        $admin = User::factory()->withRole('super_admin')->create();
        $level = DB::transactionLevel();
        $failures = [];
        foreach ($this->apiRoutes() as $r) {
            if (in_array($r->uri(), self::UNNAMED_ALLOWED, true)) {
                continue;
            }
            foreach (['abc' => ['q' => ['x']], '99999999999999999999' => ['q' => "a\0b"]] as $bad => $input) {
                $path = '/'.preg_replace_callback('/\{(\w+)\??\}/', function ($m) use ($r, $bad) {
                    $where = $r->wheres[$m[1]] ?? null;

                    return $where === null || preg_match('#^(?:'.$where.')$#u', (string) $bad) ? (string) $bad : $this->sampleParam($where);
                }, $r->uri());
                $method = $r->methods()[0];
                $this->app['auth']->forgetGuards();
                Sanctum::actingAs($admin);
                DB::beginTransaction();
                try {
                    $status = $this->json($method, $method === 'GET' ? $path.'?'.http_build_query($input) : $path, $method === 'GET' ? [] : $input)->baseResponse->getStatusCode();
                } finally {
                    while (DB::transactionLevel() > $level) {
                        DB::rollBack();
                    }
                }
                if ($status >= 500 && $status !== 503) {
                    $failures[] = "{$method} {$path}: HTTP {$status}";
                }
            }
        }

        $this->assertSame([], $failures, implode("\n", $failures));
    }

    public function test_malformed_input_answers_404_or_422_with_clear_message(): void
    {
        $this->getJson('/api/v1/lines/abc')->assertNotFound();
        $this->getJson('/api/v1/lines/99999999999999999999')->assertNotFound();
        $this->getJson('/api/v1/tv/busca?q=%C3%28')->assertStatus(422)->assertJsonPath('error', 'malformed_input');
        $this->getJson('/api/v1/news/places?uf[]=DF')->assertStatus(422)->assertJsonPath('error', 'malformed_input');
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/operational/sessions/999999/overview')->assertNotFound();
    }

    /** @return list<\Illuminate\Routing\Route> */
    private function apiRoutes(): array
    {
        return array_values(array_filter(Route::getRoutes()->getRoutes(), fn ($r) => str_starts_with($r->uri(), 'api/v1/')));
    }

    /** Valor de exemplo que respeita o where() da rota (número, texto ou uma das opções). */
    private function sampleParam(?string $where): string
    {
        if ($where === null) {
            return '999999';
        }
        foreach (['999999', 'abc', ...explode('|', $where)] as $candidate) {
            if (preg_match('#^(?:'.$where.')$#u', $candidate)) {
                return $candidate;
            }
        }

        return '999999';
    }
}
