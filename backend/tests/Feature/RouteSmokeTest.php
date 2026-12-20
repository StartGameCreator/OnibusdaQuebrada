<?php

namespace Tests\Feature;

use App\Domains\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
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
                    try {
                        $status = $this->json($method, $path, [])->baseResponse->getStatusCode();
                    } catch (\Throwable $e) {
                        $failures[] = "{$who} {$method} {$path}: ".get_class($e).': '.mb_substr($e->getMessage(), 0, 200);

                        continue;
                    }
                    if ($status >= 500 && $status !== 503) {
                        $failures[] = "{$who} {$method} {$path}: HTTP {$status}";
                    }
                }
            }
        }

        $this->assertSame([], $failures, implode("\n", $failures));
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
