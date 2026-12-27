<?php

use App\Domains\Tracking\Exceptions\TrackingException;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\RejectMalformedInput;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withBroadcasting(
        __DIR__.'/../routes/channels.php',
        ['prefix' => 'api/v1', 'middleware' => ['auth:sanctum']],
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureUserHasRole::class,
        ]);
        $middleware->throttleApi('api');
        $middleware->prependToGroup('api', RejectMalformedInput::class);
        // Não há rota "login" (a entrada é pelo Google nos sites): visitante sem sessão na API recebe 401 em JSON
        $middleware->redirectGuestsTo(fn ($request) => $request->is('api/*') ? null : '/');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn ($request) => $request->is('api/*'));
        // Recusa por regra de negócio (4xx) é resposta normal, não erro: fora do log, para o erro de verdade aparecer
        $exceptions->dontReportWhen(fn (Throwable $e) => $e instanceof TrackingException && $e->status < 500);
        // Lista onde a API espera texto (?q[]=x): pedido malformado. Continua no log, mas responde 422 e não 500
        $exceptions->render(fn (ErrorException $e, $request) => $request->is('api/*') && str_starts_with($e->getMessage(), 'Array to string conversion')
            ? response()->json(['error' => 'malformed_input', 'message' => 'Um dos campos enviados está no formato errado.'], 422) : null);
    })
    ->create();
