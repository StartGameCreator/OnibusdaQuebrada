<?php

use Illuminate\Support\Facades\Route;

// O PWA é servido separadamente (frontend/dist). A raiz da API só se identifica.
Route::get('/', fn () => response()->json([
    'name' => config('onibus.brand.name'),
    'api' => url('/api/v1'),
    'docs' => 'docs/openapi.yaml',
]));
