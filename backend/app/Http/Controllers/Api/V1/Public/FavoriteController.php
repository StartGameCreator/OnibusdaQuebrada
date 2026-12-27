<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Domains\Identity\Support\DeviceKey;
use App\Domains\Passenger\Models\Favorite;
use App\Domains\Transit\Models\BusStop;
use App\Domains\Transit\Models\TransitLine;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Linhas e pontos favoritos (anônimo, cabeçalho X-Device-Id). */
class FavoriteController extends Controller
{
    /** GET /api/v1/favorites */
    public function index(Request $request): JsonResponse
    {
        $favs = Favorite::where('device_hash', DeviceKey::fromRequest($request))->latest()->get();

        $lines = TransitLine::publiclyVisible()->whereIn('id', $favs->where('type', 'line')->pluck('ref_id'))
            ->get(['id', 'code', 'name', 'color'])->keyBy('id');
        $stops = BusStop::whereIn('id', $favs->where('type', 'stop')->pluck('ref_id'))->get(['id', 'name', 'lat', 'lng'])->keyBy('id');
        $stopLines = TransitLine::whereIn('id', $favs->where('type', 'stop')->pluck('transit_line_id')->filter())->pluck('code', 'id');

        return response()->json(['data' => $favs->map(fn (Favorite $f) => $f->type === 'line'
            ? (($l = $lines->get($f->ref_id)) ? ['id' => $f->id, 'type' => 'line', 'line' => $l] : null)
            : (($s = $stops->get($f->ref_id)) ? ['id' => $f->id, 'type' => 'stop', 'stop' => $s, 'line_id' => $f->transit_line_id, 'line_code' => $stopLines[$f->transit_line_id] ?? null] : null))
            ->filter()->values()]);
    }

    /** POST /api/v1/favorites {type: line|stop, ref_id, line_id?} */
    public function store(Request $request): JsonResponse
    {
        $hash = DeviceKey::fromRequest($request);
        $data = $request->validate([
            'type' => ['required', Rule::in(['line', 'stop'])],
            'ref_id' => ['required', 'integer', $request->input('type') === 'stop' ? 'exists:bus_stops,id' : 'exists:transit_lines,id'],
            'line_id' => ['nullable', 'integer', 'exists:transit_lines,id'],
        ]);
        abort_if(Favorite::where('device_hash', $hash)->count() >= 30, 422, 'Limite de 30 favoritos.');

        $fav = Favorite::updateOrCreate(
            ['device_hash' => $hash, 'type' => $data['type'], 'ref_id' => $data['ref_id']],
            ['transit_line_id' => $data['type'] === 'stop' ? ($data['line_id'] ?? null) : null],
        );

        return response()->json(['data' => ['id' => $fav->id, 'type' => $fav->type, 'ref_id' => $fav->ref_id]], 201);
    }

    /** DELETE /api/v1/favorites/{favorite} */
    public function destroy(Request $request, Favorite $favorite): Response
    {
        abort_unless(hash_equals($favorite->device_hash, DeviceKey::fromRequest($request)), 404);
        $favorite->delete();

        return response()->noContent();
    }
}
