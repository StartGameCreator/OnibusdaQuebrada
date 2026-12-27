<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Schedule\Models\Schedule;
use App\Domains\Schedule\Models\ServiceCalendar;
use App\Domains\Transit\Models\LineVariant;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ScheduleController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** GET /api/v1/admin/calendars */
    public function calendars(): JsonResponse
    {
        return response()->json(['data' => ServiceCalendar::orderBy('id')->get()]);
    }

    /** GET /api/v1/admin/variants/{variant}/schedules */
    public function index(LineVariant $variant): JsonResponse
    {
        $this->authorize('update', $variant->line);

        return response()->json(['data' => $variant->schedules()->with('calendar:id,code,name')->orderBy('departure_time')->get()]);
    }

    /**
     * PUT /api/v1/admin/variants/{variant}/schedules — substitui a grade de um calendário.
     * Body: {service_calendar_id, departures: ["05:10","05:40"], source, source_reference?, source_updated_at?}
     */
    public function replace(Request $request, LineVariant $variant): JsonResponse
    {
        $this->authorize('update', $variant->line);

        $data = $request->validate([
            'service_calendar_id' => ['required', 'integer', 'exists:service_calendars,id'],
            'departures' => ['present', 'array', 'max:500'],
            'departures.*' => ['date_format:H:i', 'distinct'],
            'source' => ['required', 'string', 'max:60'],
            'source_reference' => ['nullable', 'string', 'max:255'],
            'source_updated_at' => ['nullable', 'date'],
        ]);

        $isDemo = (bool) $variant->line->is_demo;

        DB::transaction(function () use ($variant, $data, $isDemo) {
            Schedule::where('line_variant_id', $variant->id)->where('service_calendar_id', $data['service_calendar_id'])->delete();
            foreach ($data['departures'] as $time) {
                Schedule::create([
                    'line_variant_id' => $variant->id,
                    'service_calendar_id' => $data['service_calendar_id'],
                    'departure_time' => $time.':00',
                    'source' => $data['source'],
                    'source_reference' => $data['source_reference'] ?? null,
                    'source_updated_at' => $data['source_updated_at'] ?? null,
                    'validation_status' => 'pending',
                    'is_demo' => $isDemo,
                ]);
            }
        });

        $this->audit->log('schedule.replaced', $variant, ['calendar' => $data['service_calendar_id'], 'count' => count($data['departures'])]);

        return $this->index($variant);
    }
}
