<?php

namespace Tests\Feature;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/** Quem erra um formulário precisa ler uma frase em português, nunca a chave "validation.required". */
class ValidationLanguageTest extends TestCase
{
    public function test_every_framework_rule_has_a_portuguese_message(): void
    {
        $en = require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php');
        $pt = require lang_path('pt_BR/validation.php');
        $keys = fn (array $a) => array_keys(Arr::dot(Arr::except($a, ['custom', 'attributes'])));

        $this->assertSame([], array_values(array_diff($keys($en), $keys($pt))));
        // Cada mensagem usa só as variáveis que a regra entrega
        foreach (Arr::dot(Arr::except($pt, ['custom', 'attributes'])) as $k => $text) {
            preg_match_all('/:[a-z]+/', $text, $used);
            preg_match_all('/:[a-z]+/', (string) Arr::get($en, $k), $known);
            $this->assertSame([], array_values(array_diff($used[0], $known[0])), $k);
        }
    }

    public function test_api_answers_in_portuguese(): void
    {
        config(['app.locale' => 'pt_BR']);
        $this->app->setLocale('pt_BR');

        $this->getJson('/api/v1/lines?q[]=1')->assertStatus(422)->assertJsonPath('message', 'O campo "busca" precisa ser um texto.');

        $v = Validator::make(['email' => 'x'], ['name' => 'required', 'email' => 'email', 'municipality_id' => 'required']);
        $this->assertSame(['Preencha o campo "nome".', 'Informe um e-mail válido em "e-mail".', 'Preencha o campo "cidade".'], $v->errors()->all());
    }
}
