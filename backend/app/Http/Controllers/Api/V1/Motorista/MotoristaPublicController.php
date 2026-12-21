<?php

namespace App\Http\Controllers\Api\V1\Motorista;

use App\Domains\Rides\Services\GoogleGeoService;
use App\Domains\Rides\Services\MercadoPagoConnectService;
use App\Domains\Rides\Services\PromoService;
use App\Domains\Rides\Services\RideService;
use App\Domains\Rides\Support\RideCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Motorista da Quebrada — rotas públicas (sem login). */
class MotoristaPublicController extends Controller
{
    public function __construct(private readonly RideService $rides, private readonly GoogleGeoService $geo) {}

    /** GET /motorista/catalog */
    public function catalog(): JsonResponse
    {
        return response()->json(['data' => [
            'categories' => collect(RideCatalog::CATEGORIES)->map(fn ($c, $k) => ['key' => $k, 'name' => $c[0], 'description' => $c[1], 'vehicle_kinds' => $c[2], 'seats' => $c[3]])->values(),
            'vehicle_kinds' => RideCatalog::VEHICLE_KINDS, 'docs' => RideCatalog::DOCS, 'payments' => RideCatalog::PAYMENTS,
            'cancel_reasons' => ['passenger' => RideCatalog::CANCEL_REASONS_PASSENGER, 'driver' => RideCatalog::CANCEL_REASONS_DRIVER],
            'rating_tags' => ['driver' => RideCatalog::RATING_TAGS_DRIVER, 'passenger' => RideCatalog::RATING_TAGS_PASSENGER],
            'google' => $this->geo->enabled(),
            // Chave de NAVEGADOR (pública por natureza, restrita ao domínio no Google Cloud); a de servidor nunca sai daqui
            'maps_browser_key' => config('services.google_maps.browser_key') ?: null, 'maps_map_id' => config('services.google_maps.map_id') ?: null,
            'checkout_enabled' => (bool) config('onibus.rides.checkout_enabled'),
            'request_timeout_seconds' => (int) config('onibus.rides.request_timeout_seconds'), 'ping_seconds' => (int) config('onibus.rides.driver_ping_seconds'),
        ]]);
    }

    private function point(Request $r): array
    {
        $d = $r->validate(['lat' => ['required', 'numeric', 'between:-34.5,5.6'], 'lng' => ['required', 'numeric', 'between:-74.5,-28']]);

        return [(float) $d['lat'], (float) $d['lng']];
    }

    /** GET /motorista/radar?lat&lng&category — motoristas disponíveis perto (posição aproximada, sem identificação). */
    public function radar(Request $r): JsonResponse
    {
        [$lat, $lng] = $this->point($r);
        $cat = $r->query('category');

        return response()->json(['data' => $this->rides->radar($lat, $lng, is_string($cat) && isset(RideCatalog::CATEGORIES[$cat]) ? $cat : null)]);
    }

    /** GET /motorista/geo/autocomplete?q&lat&lng&session */
    public function autocomplete(Request $r): JsonResponse
    {
        $d = $r->validate(['q' => ['required', 'string', 'max:120'], 'lat' => ['nullable', 'numeric'], 'lng' => ['nullable', 'numeric'], 'session' => ['required', 'string', 'max:64']]);

        return response()->json(['data' => $this->geo->autocomplete($d['q'], isset($d['lat']) ? (float) $d['lat'] : null, isset($d['lng']) ? (float) $d['lng'] : null, $d['session']), 'google' => $this->geo->enabled()]);
    }

    /** GET /motorista/geo/place/{id}?session */
    public function place(Request $r, string $id): JsonResponse
    {
        return response()->json(['data' => $this->geo->place($id, (string) $r->query('session', ''))]);
    }

    /** GET /motorista/geo/reverse?lat&lng */
    public function reverse(Request $r): JsonResponse
    {
        [$lat, $lng] = $this->point($r);

        return response()->json(['data' => $this->geo->reverse($lat, $lng)]);
    }

    /** GET /motorista/viagem/{token} — acompanhamento compartilhado (família/amigos). */
    public function shared(string $token): JsonResponse
    {
        $ride = $this->rides->shared($token);
        $ride->load(['driver.user', 'vehicle']);

        return response()->json(['data' => $ride->view('share')]);
    }

    /** GET /motorista/promocoes?municipality_id&uf */
    public function promos(Request $r, PromoService $promos): JsonResponse
    {
        $d = $r->validate(['municipality_id' => ['nullable', 'integer'], 'uf' => ['nullable', 'string', 'size:2']]);

        return response()->json(['data' => $promos->forArea($d['municipality_id'] ?? null, $d['uf'] ?? null, $r->user('sanctum'))]);
    }

    /** GET /motorista/mercadopago/callback — volta do OAuth do Mercado Pago. */
    public function mpCallback(Request $r, MercadoPagoConnectService $mp): RedirectResponse
    {
        $base = rtrim((string) config('onibus.motorista_frontend_url'), '/').'/painel/pagamentos';
        if ($r->query('error') || ! $r->query('code') || ! $r->query('state')) {
            return redirect()->away($base.'?mp=cancelado');
        }
        try {
            $mp->callback((string) $r->query('code'), (string) $r->query('state'));

            return redirect()->away($base.'?mp=ok');
        } catch (TrackingException) {
            return redirect()->away($base.'?mp=erro');
        }
    }
}
