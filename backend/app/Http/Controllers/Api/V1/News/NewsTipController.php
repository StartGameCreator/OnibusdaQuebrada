<?php

namespace App\Http\Controllers\Api\V1\News;

use App\Domains\News\Models\NewsArticle;
use App\Domains\News\Models\NewsTip;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** "Envie sua pauta": sugestão de leitor logado, visível só para a redação. */
class NewsTipController extends Controller
{
    /** POST /api/v1/news/tips */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'min:8', 'max:160'],
            'body' => ['required', 'string', 'min:30', 'max:5000'],
            'location' => ['nullable', 'string', 'max:160'],
            'municipality_id' => ['nullable', 'integer', 'exists:municipalities,id'],
            'contact_allowed' => ['sometimes', 'boolean'],
            'portal' => ['sometimes', Rule::in(NewsArticle::PORTALS)],
        ]);
        NewsTip::create([
            ...array_map(fn ($v) => is_string($v) ? trim(strip_tags($v)) : $v, $data),
            'user_id' => $request->user()->id,
        ]);

        return response()->json(['ok' => true, 'message' => ($data['portal'] ?? 'noticias') === 'politica' ? 'Pauta recebida! A redação vai apurar antes de publicar qualquer coisa. Obrigado por ajudar a fiscalizar.' : 'Pauta recebida! A redação vai avaliar. Obrigado por ajudar a contar as histórias da quebrada.'], 201);
    }
}
