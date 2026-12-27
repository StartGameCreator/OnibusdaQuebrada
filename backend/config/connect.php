<?php

/*
 * Conta central para sistemas externos (ADR-090): "Entrar com Daquebrada" na Lojas da Quebrada, na Loja na Rua e no
 * Academias da Quebrada (sistema próprio, com banco próprio; ADR-108).
 * Desligado por padrão. Um sistema só funciona com o interruptor geral ligado, o segredo e o endereço de retorno.
 */
return [
    'enabled' => (bool) env('CONNECT_ENABLED', false),

    // Validade do código de uso único (segundos)
    'code_ttl' => 60,

    // Lista fechada. O endereço de retorno vem só daqui, nunca do navegador.
    'clients' => [
        'lojas' => [
            'name' => 'Lojas da Quebrada',
            'secret' => env('CONNECT_LOJAS_SECRET'),
            'redirect_uri' => env('CONNECT_LOJAS_REDIRECT_URI'),
        ],
        'lojanarua' => [
            'name' => 'Loja na Rua',
            'secret' => env('CONNECT_LOJANARUA_SECRET'),
            'redirect_uri' => env('CONNECT_LOJANARUA_REDIRECT_URI'),
        ],
        'academias' => [
            'name' => 'Academias da Quebrada',
            'secret' => env('CONNECT_ACADEMIAS_SECRET'),
            'redirect_uri' => env('CONNECT_ACADEMIAS_REDIRECT_URI'),
        ],
    ],
];
