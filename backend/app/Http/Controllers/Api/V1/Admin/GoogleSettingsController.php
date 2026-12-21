<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Administration\Services\IntegrationSettings;
use App\Domains\Identity\Enums\RoleSlug;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Chaves do Google (login e mapas) editadas pelo superadmin. Segredos entram, mas nunca voltam inteiros. */
class GoogleSettingsController extends Controller
{
    public function __construct(private readonly IntegrationSettings $settings, private readonly AuditLogger $audit) {}

    private function guard(Request $r): void
    {
        abort_unless($r->user()->hasRole(RoleSlug::SuperAdmin), 403, 'Só o superadministrador mexe nas chaves do Google.');
    }

    /** GET /admin/google — situação de cada chave e o endereço de retorno para cadastrar no Google. */
    public function show(Request $r): JsonResponse
    {
        $this->guard($r);

        return response()->json(['data' => [
            'keys' => $this->settings->describe('google'),
            'redirect_uri' => route('api.v1.auth.google.callback'),
            'configured_redirect' => config('services.google.redirect') ?: null,
            'test_login_active' => ! config('services.google.client_id'), // com o Google ligado, só o superadmin entra com senha
        ]]);
    }

    /** PUT /admin/google {values: {chave: texto}, clear: [chave]} — vazio mantém o valor salvo. */
    public function update(Request $r): JsonResponse
    {
        $this->guard($r);
        $keys = IntegrationSettings::keysOf('google');
        $rules = ['values' => ['sometimes', 'array:'.implode(',', $keys)], 'clear' => ['sometimes', 'array'], 'clear.*' => ['string', Rule::in($keys)]];
        foreach ($keys as $key) {
            $meta = IntegrationSettings::KEYS[$key];
            $rules["values.$key"] = ['nullable', 'string', 'max:200', 'regex:'.$meta[4]];
        }
        $data = $r->validate($rules, [
            'values.google_client_id.regex' => 'O ID do cliente termina em .apps.googleusercontent.com.',
            'values.*.regex' => 'Formato de chave inválido: copie de novo no Google Cloud, sem espaços.',
        ]);
        $values = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $data['values'] ?? []);
        $changed = $this->settings->save($values, $data['clear'] ?? [], $r->user()->id);
        if ($changed) {
            $this->audit->log('integrations.google.updated', null, ['keys' => $changed, 'cleared' => array_values($data['clear'] ?? [])]);
        }

        return $this->show($r);
    }
}
