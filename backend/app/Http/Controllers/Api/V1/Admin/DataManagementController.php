<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Models\ImportRun;
use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Schedule\Models\Holiday;
use App\Domains\Transit\Models\BusStop;
use App\Domains\Transit\Models\Terminal;
use App\Http\Controllers\Controller;
use App\Jobs\ImportGtfsJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Cadastro de dados de transporte: terminais, pontos, feriados e importações GTFS. */
class DataManagementController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    private function guard(Request $request): void
    {
        abort_unless($request->user()->hasPermission('stops.manage') || $request->user()->hasPermission('lines.manage'), 403);
    }

    // ── Terminais / rodoviárias ─────────────────────────────────────────

    /** GET /api/v1/admin/terminals */
    public function terminals(Request $request): JsonResponse
    {
        $this->guard($request);

        return response()->json(['data' => Terminal::with('municipality:id,name')->orderBy('name')->get()]);
    }

    /** POST /api/v1/admin/terminals */
    public function storeTerminal(Request $request): JsonResponse
    {
        return $this->saveTerminal($request, new Terminal);
    }

    /** PUT /api/v1/admin/terminals/{terminal} */
    public function updateTerminal(Request $request, Terminal $terminal): JsonResponse
    {
        return $this->saveTerminal($request, $terminal);
    }

    private function saveTerminal(Request $request, Terminal $terminal): JsonResponse
    {
        $this->guard($request);
        $data = $request->validate([
            'municipality_id' => ['required', 'integer', 'exists:municipalities,id'],
            'administrative_region_id' => ['nullable', 'integer', 'exists:administrative_regions,id'],
            'name' => ['required', 'string', 'max:255'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'address' => ['nullable', 'string', 'max:255'],
            'is_accessible' => ['nullable', 'boolean'],
            'source' => ['required', 'string', 'max:60'],
            'source_reference' => ['nullable', 'string', 'max:255'],
            'validation_status' => ['sometimes', Rule::in(['pending', 'validated', 'rejected'])],
        ]);

        $created = ! $terminal->exists;
        $terminal->fill($data)->save();
        cache()->forget('onibus:terminals:real');
        cache()->forget('onibus:terminals:demo');
        $this->audit->log('transit.terminal.saved', $terminal);

        return response()->json(['data' => $terminal], $created ? 201 : 200);
    }

    // ── Pontos ───────────────────────────────────────────────────────────

    /** GET /api/v1/admin/stops?q= */
    public function stops(Request $request): JsonResponse
    {
        $this->guard($request);
        $q = trim((string) $request->query('q'));

        return response()->json(BusStop::query()
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->whereLikeText('name', "%$q%")->orWhereLikeText('code', "$q%")))
            ->orderBy('name')->paginate(50));
    }

    /** PUT /api/v1/admin/stops/{stop} */
    public function updateStop(Request $request, BusStop $stop): JsonResponse
    {
        $this->guard($request);
        $stop->update($request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:40'],
            'lat' => ['sometimes', 'numeric', 'between:-90,90'],
            'lng' => ['sometimes', 'numeric', 'between:-180,180'],
            'has_shelter' => ['nullable', 'boolean'],
            'is_accessible' => ['nullable', 'boolean'],
            'validation_status' => ['sometimes', Rule::in(['pending', 'validated', 'rejected'])],
        ]));
        $this->audit->log('transit.stop.updated', $stop);

        return response()->json(['data' => $stop]);
    }

    // ── Feriados ─────────────────────────────────────────────────────────

    /** GET /api/v1/admin/holidays?year= */
    public function holidays(Request $request): JsonResponse
    {
        $this->guard($request);
        $year = (int) ($request->query('year') ?: now()->year);

        return response()->json(['data' => Holiday::whereYear('date', $year)->orderBy('date')->get()]);
    }

    /** POST /api/v1/admin/holidays */
    public function storeHoliday(Request $request): JsonResponse
    {
        $this->guard($request);
        $data = $request->validate([
            'date' => ['required', 'date'],
            'name' => ['required', 'string', 'max:120'],
            'scope' => ['required', Rule::in(['national', 'state', 'municipal'])],
            'state_id' => ['nullable', 'integer', 'exists:states,id'],
            'municipality_id' => ['nullable', 'required_if:scope,municipal', 'integer', 'exists:municipalities,id'],
            'source' => ['required', 'string', 'max:120'],
        ]);
        $holiday = Holiday::create($data);
        $this->audit->log('schedule.holiday.created', $holiday);

        return response()->json(['data' => $holiday], 201);
    }

    /** DELETE /api/v1/admin/holidays/{holiday} */
    public function destroyHoliday(Request $request, Holiday $holiday): Response
    {
        $this->guard($request);
        $holiday->delete();

        return response()->noContent();
    }

    // ── Importações GTFS ─────────────────────────────────────────────────

    /** GET /api/v1/admin/imports */
    public function imports(Request $request): JsonResponse
    {
        $this->guard($request);

        return response()->json(['data' => ImportRun::latest()->limit(50)->get()]);
    }

    /** POST /api/v1/admin/imports/gtfs (multipart: file, source, municipality_id, company_id?) */
    public function importGtfs(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('lines.manage'), 403);
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:zip', 'max:204800'], // até 200 MB
            'source' => ['required', 'string', 'max:120'],
            'municipality_id' => ['required', 'integer', 'exists:municipalities,id'],
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
        ]);

        $path = $request->file('file')->store('imports', 'local');
        $run = ImportRun::create([
            'type' => 'gtfs', 'source' => $data['source'], 'company_id' => $data['company_id'] ?? null,
            'file_path' => $path, 'status' => 'queued', 'created_by' => $request->user()->id,
        ]);
        ImportGtfsJob::dispatch($run->id, (int) $data['municipality_id']);
        $this->audit->log('import.gtfs.queued', $run, ['source' => $data['source']]);

        return response()->json(['data' => $run->fresh()], 202);
    }
}
