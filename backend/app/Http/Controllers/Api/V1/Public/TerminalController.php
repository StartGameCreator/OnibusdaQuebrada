<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Domains\Transit\Models\LineVariant;
use App\Domains\Transit\Models\Terminal;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class TerminalController extends Controller
{
    /** GET /api/v1/terminals — terminais/rodoviárias com as linhas que partem e chegam (para criar alertas) */
    public function index(): JsonResponse
    {
        $terminals = Terminal::query()
            ->when(app()->isProduction(), fn ($q) => $q->where('is_demo', false))
            ->orderBy('name')
            ->get(['id', 'name', 'lat', 'lng', 'is_demo']);

        $variants = LineVariant::query()
            ->where(fn ($q) => $q->whereIn('origin_terminal_id', $terminals->pluck('id'))->orWhereIn('destination_terminal_id', $terminals->pluck('id')))
            ->whereHas('line', fn ($q) => $q->where('is_active', true))
            ->with('line:id,code')
            ->get();

        return response()->json(['data' => $terminals->map(fn (Terminal $t) => [
            'id' => $t->id,
            'name' => $t->name,
            'lat' => $t->lat,
            'lng' => $t->lng,
            'is_demo' => $t->is_demo,
            'departures' => $variants->where('origin_terminal_id', $t->id)->map(fn ($v) => ['line_id' => $v->transit_line_id, 'line_code' => $v->line->code, 'destination' => $v->destination])->values(),
            'arrivals' => $variants->where('destination_terminal_id', $t->id)->map(fn ($v) => ['line_id' => $v->transit_line_id, 'line_code' => $v->line->code, 'origin' => $v->origin, 'destination' => $v->destination])->values(),
        ])]);
    }
}
