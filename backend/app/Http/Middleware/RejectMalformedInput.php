<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Str;
use ReflectionNamedType;
use Symfony\Component\HttpFoundation\Response;

/**
 * Barra na porta o que o PostgreSQL recusaria com erro 500 (o SQLite dos testes aceita calado):
 * id de rota que não cabe no tipo da coluna (texto em bigint, número grande demais, UUID inválido) responde 404,
 * e texto com byte nulo ou UTF-8 quebrado responde 422. Roda antes do SubstituteBindings.
 */
class RejectMalformedInput
{
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        if ($route instanceof Route && ! $this->routeIdsFit($route)) {
            abort(404);
        }

        $ok = true;
        $check = function (mixed $v) use (&$ok): void {
            if (is_string($v) && (str_contains($v, "\0") || ! mb_check_encoding($v, 'UTF-8'))) {
                $ok = false;
            }
        };
        $input = $request->input();
        array_walk_recursive($input, $check);
        if (! $ok) {
            return response()->json(['error' => 'malformed_input', 'message' => 'O texto enviado tem caracteres inválidos.'], 422);
        }

        return $next($request);
    }

    /** Confere cada parâmetro da rota com o tipo que o controller espera. */
    private function routeIdsFit(Route $route): bool
    {
        // Os sem binding (int $id) são passados na ordem da rota; os de model, pelo nome
        $values = $route->parametersWithoutNulls();
        foreach ($route->signatureParameters() as $p) {
            $type = $p->getType();
            $value = $values[$p->getName()] ?? $values[Str::snake($p->getName())] ?? null;
            if (! $type instanceof ReflectionNamedType || ! is_string($value)) {
                continue;
            }
            if (is_subclass_of($type->getName(), Model::class) && is_subclass_of($type->getName(), UrlRoutable::class)) {
                $model = new ($type->getName());
                $key = $route->bindingFieldFor($p->getName()) ?? $model->getRouteKeyName();
                if ($key === $model->getKeyName() && $model->getKeyType() === 'int' && ! self::isId($value)) {
                    return false;
                }
                if (in_array($key, ['public_id', 'uuid'], true) && ! Str::isUuid($value)) {
                    return false;
                }
            }
        }
        // Número maior que um bigint não é id de nada, seja qual for o nome do parâmetro no controller
        foreach ($values as $value) {
            if (is_string($value) && ctype_digit($value) && ! self::isId($value)) {
                return false;
            }
        }

        return true;
    }

    private static function isId(string $value): bool
    {
        return ctype_digit($value) && strlen(ltrim($value, '0')) <= 18;
    }
}
