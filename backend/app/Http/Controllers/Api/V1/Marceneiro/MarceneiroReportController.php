<?php

namespace App\Http\Controllers\Api\V1\Marceneiro;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Marcenaria\Engine\Report;
use App\Domains\Marcenaria\Engine\Xlsx;
use App\Domains\Marcenaria\Erp\ReportService;
use App\Domains\Marcenaria\Services\WorkshopAccess;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Relatórios gerenciais com exportação CSV e Excel; o PDF sai da página de impressão (ADR-083). */
class MarceneiroReportController extends Controller
{
    public function __construct(private readonly WorkshopAccess $access, private readonly ReportService $reports, private readonly AuditLogger $audit) {}

    public function catalog(Request $r, int $workshop): JsonResponse
    {
        $m = $this->access->member($r->user(), $workshop);
        $this->access->requireModule($m->workshop, 'reports');

        return response()->json(['data' => $this->reports->catalog($m)]);
    }

    public function show(Request $r, int $workshop, string $key)
    {
        $m = $this->access->member($r->user(), $workshop);
        $this->access->requireModule($m->workshop, 'reports');
        $d = $r->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'], 'format' => ['nullable', 'in:json,csv,xlsx']]);
        if ((strtotime($d['to']) - strtotime($d['from'])) / 86400 > 731) {
            throw new TrackingException('period_too_long', 'Escolha até dois anos.', 422);
        }
        $rep = $this->reports->build($m, $key, $d['from'], $d['to']);
        $format = $d['format'] ?? 'json';
        if ($format === 'json') {
            return response()->json(['data' => $rep]);
        }
        $this->audit->log('marcenaria.report_export', null, ['report' => $key, 'format' => $format, 'from' => $d['from'], 'to' => $d['to'], 'rows' => count($rep['rows'])], $m->user_id);
        $name = Str::slug($rep['label']).'-'.$d['from'].'-a-'.$d['to'];
        $title = $rep['title'].' · '.$m->workshop->trade_name;
        if ($format === 'csv') {
            return response(Report::csv($title, $rep['columns'], $rep['rows'], $rep['totals']), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => "attachment; filename=\"{$name}.csv\""]);
        }

        return response(Xlsx::build($title, $rep['columns'], $rep['rows'], $rep['totals'], $rep['label']), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Content-Disposition' => "attachment; filename=\"{$name}.xlsx\""]);
    }
}
