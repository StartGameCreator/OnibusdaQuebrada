<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Domains\Identity\Support\DeviceKey;
use App\Domains\Notification\Models\AppNotification;
use App\Domains\Notification\Models\PassengerAlert;
use App\Domains\Notification\Models\PushSubscription;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Alertas do passageiro, sem cadastro: "avise quando o ônibus para X sair/chegar no terminal T".
 * O aparelho se identifica pelo cabeçalho X-Device-Id (aleatório; o servidor guarda só o hash).
 */
class PassengerAlertController extends Controller
{
    private const MAX_ACTIVE = 10;

    /** GET /api/v1/passenger-alerts */
    public function index(Request $request): JsonResponse
    {
        $hash = DeviceKey::fromRequest($request);

        return response()->json(['data' => PassengerAlert::where('device_hash', $hash)->with(['terminal:id,name', 'stop:id,name', 'line:id,code'])
            ->latest()->limit(50)->get()->map(fn (PassengerAlert $a) => $a->toApiArray())]);
    }

    /** POST /api/v1/passenger-alerts {terminal_id, event, line_id?, destination?, repeat?} */
    public function store(Request $request): JsonResponse
    {
        $hash = DeviceKey::fromRequest($request);
        $data = $request->validate([
            'event' => ['required', Rule::in(['arrival', 'departure', 'approaching'])],
            'terminal_id' => ['required_unless:event,approaching', 'nullable', 'integer', 'exists:terminals,id'],
            'bus_stop_id' => ['required_if:event,approaching', 'nullable', 'integer', 'exists:bus_stops,id'],
            'minutes_before' => ['nullable', 'integer', 'between:1,30'],
            'line_id' => ['nullable', 'integer', 'exists:transit_lines,id'],
            'destination' => ['nullable', 'string', 'max:255'],
            'repeat' => ['sometimes', 'boolean'],
        ]);

        $active = PassengerAlert::where('device_hash', $hash)->where('is_active', true)->where('active_until', '>', now())->count();
        if ($active >= self::MAX_ACTIVE) {
            return response()->json(['error' => 'too_many_alerts', 'message' => 'Você já tem '.self::MAX_ACTIVE.' alertas ativos. Apague algum para criar outro.'], 422);
        }

        $repeat = (bool) ($data['repeat'] ?? false);
        $alert = PassengerAlert::create([
            'device_hash' => $hash,
            'terminal_id' => $data['event'] === 'approaching' ? null : $data['terminal_id'],
            'bus_stop_id' => $data['event'] === 'approaching' ? $data['bus_stop_id'] : null,
            'minutes_before' => $data['event'] === 'approaching' ? ($data['minutes_before'] ?? 5) : null,
            'event' => $data['event'],
            'transit_line_id' => $data['line_id'] ?? null,
            'destination' => isset($data['destination']) ? trim($data['destination']) : null,
            'repeat' => $repeat,
            'is_active' => true,
            // "Uma vez": vale até 12 h. "Sempre": vale 30 dias.
            'active_until' => $repeat ? now()->addDays(30) : now()->addHours(12),
        ]);

        return response()->json([
            'data' => $alert->load(['terminal:id,name', 'stop:id,name', 'line:id,code'])->toApiArray(),
            'message' => 'Alerta criado. Você será avisado no app'.(PushSubscription::where('device_hash', $hash)->exists() ? ' e por notificação no celular.' : '.'),
        ], 201);
    }

    /** DELETE /api/v1/passenger-alerts/{alert} */
    public function destroy(Request $request, PassengerAlert $alert): Response
    {
        abort_unless(hash_equals($alert->device_hash, DeviceKey::fromRequest($request)), 404);
        $alert->delete();

        return response()->noContent();
    }

    /** GET /api/v1/notifications — avisos recebidos por este aparelho */
    public function notifications(Request $request): JsonResponse
    {
        $hash = DeviceKey::fromRequest($request);
        $q = AppNotification::where('device_hash', $hash);

        return response()->json([
            'unread' => (clone $q)->whereNull('read_at')->count(),
            'data' => $q->latest()->limit(30)->get()->map(fn (AppNotification $n) => $n->toApiArray()),
        ]);
    }

    /** POST /api/v1/notifications/read */
    public function markRead(Request $request): JsonResponse
    {
        AppNotification::where('device_hash', DeviceKey::fromRequest($request))->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['ok' => true]);
    }

    /** POST /api/v1/push-subscriptions {endpoint, keys: {p256dh, auth}} */
    public function subscribePush(Request $request): JsonResponse
    {
        $hash = DeviceKey::fromRequest($request);
        $data = $request->validate([
            'endpoint' => ['required', 'url', 'starts_with:https://', 'max:500'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
        ]);

        PushSubscription::updateOrCreate(['endpoint' => $data['endpoint']], [
            'device_hash' => $hash,
            'user_id' => $request->user('sanctum')?->id,
            'public_key' => $data['keys']['p256dh'],
            'auth_token' => $data['keys']['auth'],
        ]);

        return response()->json(['ok' => true], 201);
    }
}
