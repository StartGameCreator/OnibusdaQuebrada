<?php

namespace App\Http\Controllers\Api\V1\Mecanicos;

use App\Domains\Mecanica\Models\Booking;
use App\Domains\Mecanica\Models\Notification;
use App\Domains\Mecanica\Models\Review;
use App\Domains\Mecanica\Models\Workshop;
use App\Domains\Mecanica\Services\BookingService;
use App\Domains\Mecanica\Services\GoogleAgenda;
use App\Domains\Mecanica\Services\MeView;
use App\Domains\Mecanica\Services\ReviewService;
use App\Domains\Mecanica\Support\MeCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Lado do cliente: horários livres, pedido, acompanhamento pelo link pessoal, conta, avaliações e denúncias. */
class MecanicosBookingController extends Controller
{
    public function __construct(private readonly BookingService $bookings, private readonly GoogleAgenda $agenda, private readonly ReviewService $reviews) {}

    private function workshop(string $slug): Workshop
    {
        return Workshop::live()->where('slug', $slug)->first() ?? throw new TrackingException('not_found', 'Oficina não encontrada.', 404);
    }

    private function days(Request $r, Workshop $w, int $serviceId, ?int $except = null): JsonResponse
    {
        $d = $r->validate(['from' => ['required', 'date_format:Y-m-d'], 'days' => ['nullable', 'integer', 'between:1,31']]);
        $synced = $this->agenda->fresh($w->id, 120);

        return response()->json(['data' => $this->bookings->availability($w, $this->bookings->service($w, $serviceId), $d['from'], (int) ($d['days'] ?? 14), false, $except),
            'meta' => ['timezone' => $w->timezone, 'calendar_ok' => $synced, 'needs_confirmation' => ! $w->rules()['auto_confirm'], 'max_days' => $w->rules()['max_days']]])->header('Cache-Control', 'no-store');
    }

    /** GET /mecanicos/oficinas/{slug}/horarios?service_id=&from=&days= */
    public function availability(Request $r, string $slug): JsonResponse
    {
        $w = $this->workshop($slug);
        if (! $this->bookings->bookable($w)) {
            throw new TrackingException('booking_off', 'Esta oficina não está recebendo agendamentos pelo site agora.', 422);
        }

        return $this->days($r, $w, (int) $r->validate(['service_id' => ['required', 'integer']])['service_id']);
    }

    /** Campos do pedido (o painel da oficina usa os mesmos). */
    public static function rules(): array
    {
        return ['request_key' => ['required', 'uuid'], 'service_id' => ['required', 'integer'], 'date' => ['required', 'date_format:Y-m-d'], 'time' => ['required', 'date_format:H:i'], 'name' => ['required', 'string', 'min:2', 'max:100'],
            'phone' => ['required', 'string', 'max:25'], 'whatsapp' => ['nullable', 'string', 'max:25'], 'email' => ['nullable', 'email', 'max:190'], 'vehicle_make' => ['required', 'string', 'max:40'], 'vehicle_model' => ['required', 'string', 'max:60'],
            'vehicle_year' => ['nullable', 'integer', 'between:1950,'.(date('Y') + 1)], 'vehicle_plate' => ['nullable', 'string', 'regex:/^[A-Za-z]{3}-?\d[A-Za-z0-9]\d{2}$/'], 'vehicle_km' => ['nullable', 'integer', 'between:0,3000000'],
            'problem' => ['nullable', 'string', 'max:1000'], 'notes' => ['nullable', 'string', 'max:600']];
    }

    /** POST /mecanicos/oficinas/{slug}/agendamentos — com ou sem conta. A caixa "site" é armadilha para robôs. */
    public function store(Request $r, string $slug): JsonResponse
    {
        $d = $r->validate(array_replace(self::rules(), ['problem' => ['required', 'string', 'min:3', 'max:1000'], 'consent' => ['accepted'], 'site' => ['prohibited']]), ['consent.accepted' => 'Aceite o uso dos seus dados para a oficina atender o pedido.']);
        $b = $this->bookings->create($this->workshop($slug), $d, $r->user('sanctum'));

        return response()->json(['data' => MeView::customerBooking($b->load('workshop.municipality', 'events'))], $b->wasRecentlyCreated ? 201 : 200);
    }

    // ------------------------------------------------------------------ acompanhamento pelo link pessoal

    private function out(Booking $b): JsonResponse
    {
        return response()->json(['data' => MeView::customerBooking($b->refresh()->load('workshop.municipality', 'events'))])->header('Cache-Control', 'no-store');
    }

    public function track(string $token): JsonResponse
    {
        return $this->out($this->bookings->byToken($token));
    }

    public function trackAvailability(Request $r, string $token): JsonResponse
    {
        $b = $this->bookings->byToken($token);

        return $this->days($r, $b->workshop, (int) $b->service_id, $b->id);
    }

    public function cancel(Request $r, string $token): JsonResponse
    {
        $d = $r->validate(['reason' => ['nullable', 'string', 'max:300']]);

        return $this->out($this->bookings->cancelByCustomer($this->bookings->byToken($token), $d['reason'] ?? null, $r->user('sanctum')));
    }

    public function reschedule(Request $r, string $token): JsonResponse
    {
        $d = $r->validate(['date' => ['required', 'date_format:Y-m-d'], 'time' => ['required', 'date_format:H:i']]);
        $b = $this->bookings->byToken($token);

        return $this->out($this->bookings->reschedule($b->workshop, $b, $d['date'], $d['time'], 'customer', $r->user('sanctum')));
    }

    /** DELETE /mecanicos/agendamentos/{token}/dados — LGPD: apaga os dados pessoais de um agendamento encerrado. */
    public function erase(string $token): JsonResponse
    {
        $b = $this->bookings->byToken($token);
        $this->bookings->anonymize($b);

        return $this->out($b);
    }

    // ------------------------------------------------------------------ com conta

    /** GET /mecanicos/minha-conta — agendamentos, avaliações e avisos da pessoa. */
    public function account(Request $r): JsonResponse
    {
        $id = $r->user()->id;
        $done = Booking::where('customer_user_id', $id)->where('status', 'done')->pluck('workshop_id')->unique();

        return response()->json(['data' => ['bookings' => Booking::with('workshop.municipality', 'events')->where('customer_user_id', $id)->orderByDesc('starts_at')->limit(100)->get()->map(fn ($b) => MeView::customerBooking($b)),
            'reviews' => Review::with('user:id,name', 'workshop:id,name,slug')->where('user_id', $id)->orderByDesc('id')->get()->map(fn ($x) => MeView::review($x, $id) + ['workshop' => $x->workshop?->only('name', 'slug'), 'hidden' => $x->status === 'hidden']),
            'to_review' => Workshop::live()->whereIn('id', $done->diff(Review::where('user_id', $id)->pluck('workshop_id')))->get(['id', 'name', 'slug'])->map->only('name', 'slug')]]);
    }

    public function attach(Request $r, string $token): JsonResponse
    {
        $b = $this->bookings->byToken($token);
        $this->bookings->attach($b, $r->user());

        return $this->out($b);
    }

    /** GET /mecanicos/avisos */
    public function notices(Request $r): JsonResponse
    {
        $q = Notification::where('user_id', $r->user()->id)->where('channel', 'internal');

        return response()->json(['data' => (clone $q)->orderByDesc('id')->limit(40)->get()->map(fn ($n) => $n->only('id', 'title', 'body', 'link') + ['read' => $n->read_at !== null, 'at' => $n->created_at->toIso8601String()]), 'meta' => ['unread' => (clone $q)->whereNull('read_at')->count()]]);
    }

    public function readNotices(Request $r): JsonResponse
    {
        Notification::where('user_id', $r->user()->id)->where('channel', 'internal')->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public function review(Request $r, string $slug): JsonResponse
    {
        $score = ['required', 'integer', 'between:1,5'];
        $d = $r->validate(['service' => $score, 'quality' => $score, 'deadline' => $score, 'organization' => $score, 'value' => $score, 'comment' => ['nullable', 'string', 'max:1000']]);
        $x = $this->reviews->save($r->user(), $this->workshop($slug), array_map('intval', array_diff_key($d, ['comment' => 1])), $d['comment'] ?? null);

        return response()->json(['data' => MeView::review($x->load('user:id,name'), $r->user()->id)], $x->wasRecentlyCreated ? 201 : 200);
    }

    public function deleteReview(Request $r, string $slug): JsonResponse
    {
        $this->reviews->delete($r->user(), $this->workshop($slug));

        return response()->json(['ok' => true]);
    }

    public function report(Request $r, string $slug): JsonResponse
    {
        $d = $r->validate(['target' => ['required', Rule::in(['workshop', 'review', 'photo', 'video'])], 'id' => ['required', 'integer'], 'reason' => ['required', Rule::in(array_keys(MeCatalog::REPORT_REASONS))], 'note' => ['nullable', 'string', 'max:400']]);
        $this->reviews->report($r->user(), $this->workshop($slug), $d['target'], (int) $d['id'], $d['reason'], $d['note'] ?? null);

        return response()->json(['ok' => true], 201);
    }
}
