<?php

namespace App\Integrations\GTFS;

use App\Domains\Schedule\Models\Schedule;
use App\Domains\Schedule\Models\ServiceCalendar;
use App\Domains\Transit\Models\BusStop;
use App\Domains\Transit\Models\LineVariant;
use App\Domains\Transit\Models\Terminal;
use App\Domains\Transit\Models\TransitLine;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use ZipArchive;

/**
 * Importa um feed GTFS estático (ex.: SEMOB-DF) para o catálogo:
 *  stops.txt → pontos (location_type=1 → terminais) · routes.txt → linhas · trips.txt → sentidos
 *  shapes.txt → trajeto · stop_times.txt → sequência de paradas e horário de partida de cada viagem
 *  calendar.txt → calendários de serviço.
 * Tudo entra com a fonte informada e `validation_status = pending`; nada é inventado.
 * Reimportar o mesmo feed atualiza os registros (chave: source + source_reference).
 */
final class GtfsImporter
{
    private array $warnings = [];

    private array $stats = ['stops' => 0, 'terminals' => 0, 'lines' => 0, 'variants' => 0, 'route_stops' => 0, 'calendars' => 0, 'schedules' => 0];

    /**
     * @return array{stats: array<string, int>, warnings: list<string>}
     */
    public function import(string $zipPath, string $source, int $municipalityId, ?int $companyId = null): array
    {
        $dir = $this->extract($zipPath);

        try {
            foreach (['stops.txt', 'routes.txt', 'trips.txt', 'stop_times.txt'] as $required) {
                if (! is_file("$dir/$required")) {
                    throw new RuntimeException("Arquivo obrigatório ausente no GTFS: $required");
                }
            }

            $tag = 'gtfs:'.$source;
            $updatedAt = $this->feedDate($dir) ?? now();

            DB::transaction(function () use ($dir, $source, $tag, $updatedAt, $municipalityId, $companyId) {
                [$stopIds, $terminalIds, $parentOf] = $this->importStops($dir, $tag, $updatedAt, $municipalityId);
                $lineIds = $this->importRoutes($dir, $tag, $updatedAt, $municipalityId, $companyId);
                $calendarIds = $this->importCalendars($dir, $source);
                $shapes = is_file("$dir/shapes.txt") ? $this->readShapes($dir) : [];
                $this->importTrips($dir, $tag, $updatedAt, $lineIds, $stopIds, $terminalIds, $parentOf, $calendarIds, $shapes);
            });

            return ['stats' => $this->stats, 'warnings' => array_slice($this->warnings, 0, 200)];
        } finally {
            $this->cleanup($dir);
        }
    }

    // ── Leitura ─────────────────────────────────────────────────────────

    private function extract(string $zipPath): string
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('Não foi possível abrir o arquivo GTFS (.zip).');
        }
        $dir = sys_get_temp_dir().'/gtfs_'.bin2hex(random_bytes(6));
        mkdir($dir, 0700, true);
        // Extrai só os .txt do nível raiz (ignora caminhos com diretórios — evita path traversal)
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (preg_match('/^[A-Za-z_]+\.txt$/', basename($name)) && ! str_contains($name, '..')) {
                file_put_contents($dir.'/'.basename($name), $zip->getFromIndex($i));
            }
        }
        $zip->close();

        return $dir;
    }

    private function cleanup(string $dir): void
    {
        foreach (glob("$dir/*") ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($dir);
    }

    /** Itera um CSV GTFS como arrays associativos (remove BOM, tolera colunas extras). */
    private function rows(string $file): \Generator
    {
        $h = fopen($file, 'r');
        $header = fgetcsv($h, escape: '');
        if (! $header) {
            fclose($h);

            return;
        }
        $header = array_map(fn ($c) => trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $c)), $header);
        while (($row = fgetcsv($h, escape: '')) !== false) {
            if ($row === [null]) {
                continue;
            }
            yield array_combine($header, array_pad(array_slice($row, 0, count($header)), count($header), ''));
        }
        fclose($h);
    }

    private function feedDate(string $dir): ?CarbonImmutable
    {
        if (! is_file("$dir/feed_info.txt")) {
            return null;
        }
        foreach ($this->rows("$dir/feed_info.txt") as $r) {
            $d = $r['feed_start_date'] ?? '';
            if (preg_match('/^\d{8}$/', $d)) {
                return CarbonImmutable::createFromFormat('Ymd', $d)->startOfDay();
            }
        }

        return null;
    }

    // ── Importação ─────────────────────────────────────────────────────

    private function importStops(string $dir, string $tag, $updatedAt, int $municipalityId): array
    {
        $stopIds = [];
        $terminalIds = [];
        $parentOf = [];

        foreach ($this->rows("$dir/stops.txt") as $r) {
            $lat = (float) ($r['stop_lat'] ?? 0);
            $lng = (float) ($r['stop_lon'] ?? 0);
            if (! $lat || ! $lng) {
                $this->warnings[] = "Ponto {$r['stop_id']} sem coordenadas — ignorado.";

                continue;
            }
            $prov = ['source' => $tag, 'source_updated_at' => $updatedAt, 'validation_status' => 'pending'];

            if (($r['location_type'] ?? '') === '1') {
                $t = Terminal::updateOrCreate(['source' => $tag, 'source_reference' => $r['stop_id']], [
                    'municipality_id' => $municipalityId, 'name' => $r['stop_name'] ?: $r['stop_id'], 'lat' => $lat, 'lng' => $lng,
                    'is_accessible' => ($r['wheelchair_boarding'] ?? '') === '1' ? true : null, ...$prov,
                ]);
                $terminalIds[$r['stop_id']] = $t->id;
                $this->stats['terminals']++;

                continue;
            }

            $s = BusStop::updateOrCreate(['source' => $tag, 'source_reference' => $r['stop_id']], [
                'municipality_id' => $municipalityId,
                'code' => ($r['stop_code'] ?? '') ?: $r['stop_id'],
                'name' => $r['stop_name'] ?: $r['stop_id'],
                'lat' => $lat, 'lng' => $lng,
                'is_accessible' => ($r['wheelchair_boarding'] ?? '') === '1' ? true : null,
                ...$prov,
            ]);
            $stopIds[$r['stop_id']] = $s->id;
            if (! empty($r['parent_station'])) {
                $parentOf[$r['stop_id']] = $r['parent_station'];
            }
            $this->stats['stops']++;
        }

        return [$stopIds, $terminalIds, $parentOf];
    }

    private function importRoutes(string $dir, string $tag, $updatedAt, int $municipalityId, ?int $companyId): array
    {
        $ids = [];
        foreach ($this->rows("$dir/routes.txt") as $r) {
            $code = ($r['route_short_name'] ?? '') ?: $r['route_id'];
            $color = preg_match('/^[0-9A-Fa-f]{6}$/', $r['route_color'] ?? '') ? '#'.strtoupper($r['route_color']) : null;
            $line = TransitLine::withTrashed()->updateOrCreate(['source' => $tag, 'source_reference' => $r['route_id']], [
                'company_id' => $companyId,
                'municipality_id' => $municipalityId,
                'code' => $code,
                'name' => ($r['route_long_name'] ?? '') ?: $code,
                'service_type' => 'urban',
                'color' => $color,
                'is_active' => true,
                'is_demo' => false,
                'source_updated_at' => $updatedAt,
                'validation_status' => 'pending',
            ]);
            if ($line->trashed()) {
                $line->restore();
            }
            $ids[$r['route_id']] = $line->id;
            $this->stats['lines']++;
        }

        return $ids;
    }

    private function importCalendars(string $dir, string $source): array
    {
        $ids = [];
        if (! is_file("$dir/calendar.txt")) {
            $this->warnings[] = 'calendar.txt ausente: horários serão associados ao calendário de dias úteis (DU) e precisam de revisão.';

            return $ids;
        }
        $days = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
        foreach ($this->rows("$dir/calendar.txt") as $r) {
            $attrs = ['name' => mb_substr("GTFS {$source} — {$r['service_id']}", 0, 80)];
            foreach ($days as $d) {
                $attrs[$d] = ($r[$d] ?? '0') === '1';
            }
            $attrs['starts_on'] = preg_match('/^\d{8}$/', $r['start_date'] ?? '') ? Carbon::createFromFormat('Ymd', $r['start_date'])->toDateString() : null;
            $attrs['ends_on'] = preg_match('/^\d{8}$/', $r['end_date'] ?? '') ? Carbon::createFromFormat('Ymd', $r['end_date'])->toDateString() : null;
            $code = mb_substr('G-'.preg_replace('/[^A-Za-z0-9]/', '', $source).'-'.$r['service_id'], 0, 40);
            $ids[$r['service_id']] = ServiceCalendar::updateOrCreate(['code' => $code], $attrs)->id;
            $this->stats['calendars']++;
        }

        return $ids;
    }

    /** @return array<string, list<array{0: float, 1: float}>> shape_id => [[lng, lat], ...] */
    private function readShapes(string $dir): array
    {
        $pts = [];
        foreach ($this->rows("$dir/shapes.txt") as $r) {
            $pts[$r['shape_id']][(int) $r['shape_pt_sequence']] = [round((float) $r['shape_pt_lon'], 6), round((float) $r['shape_pt_lat'], 6)];
        }
        foreach ($pts as &$p) {
            ksort($p);
            $p = array_values($p);
        }

        return $pts;
    }

    private function importTrips(string $dir, string $tag, $updatedAt, array $lineIds, array $stopIds, array $terminalIds, array $parentOf, array $calendarIds, array $shapes): void
    {
        // 1) Viagens: escolhe a 1ª viagem de cada (linha, sentido, letreiro) como representante do itinerário
        $trips = [];
        $representative = [];
        foreach ($this->rows("$dir/trips.txt") as $r) {
            if (! isset($lineIds[$r['route_id']])) {
                $this->warnings[] = "Viagem {$r['trip_id']} referencia linha inexistente {$r['route_id']}.";

                continue;
            }
            $dirId = ($r['direction_id'] ?? '') === '1' ? 1 : 0;
            $key = $r['route_id'].'|'.$dirId.'|'.($r['trip_headsign'] ?? '');
            $trips[$r['trip_id']] = ['key' => $key, 'service' => $r['service_id'], 'shape' => $r['shape_id'] ?? null];
            $representative[$key] ??= ['trip' => $r['trip_id'], 'route' => $r['route_id'], 'dir' => $dirId, 'headsign' => $r['trip_headsign'] ?? null, 'shape' => $r['shape_id'] ?? null];
        }
        $repTrips = array_flip(array_column($representative, 'trip'));

        // 2) stop_times em fluxo: sequência só das viagens representantes; 1ª partida de todas as viagens
        $sequences = [];
        $firstDeparture = [];
        foreach ($this->rows("$dir/stop_times.txt") as $r) {
            $tid = $r['trip_id'];
            if (! isset($trips[$tid])) {
                continue;
            }
            $seq = (int) $r['stop_sequence'];
            if (isset($repTrips[$tid])) {
                $sequences[$tid][$seq] = $r['stop_id'];
            }
            $time = ($r['departure_time'] ?? '') ?: ($r['arrival_time'] ?? '');
            if ($time !== '' && (! isset($firstDeparture[$tid]) || $seq < $firstDeparture[$tid]['seq'])) {
                $firstDeparture[$tid] = ['seq' => $seq, 'time' => $time];
            }
        }

        // 3) Sentidos (variantes) com trajeto, terminais e sequência de paradas
        $variantIds = [];
        foreach ($representative as $key => $rep) {
            $seq = $sequences[$rep['trip']] ?? [];
            ksort($seq);
            $stopsOrdered = array_values($seq);
            $first = $stopsOrdered[0] ?? null;
            $last = $stopsOrdered ? end($stopsOrdered) : null;
            $nameOf = fn ($sid) => $sid ? (BusStop::find($stopIds[$sid] ?? 0)?->name ?? $sid) : '—';

            $coords = $rep['shape'] && isset($shapes[$rep['shape']]) ? $shapes[$rep['shape']] : array_values(array_filter(array_map(
                fn ($sid) => ($s = BusStop::find($stopIds[$sid] ?? 0)) ? [(float) $s->lng, (float) $s->lat] : null, $stopsOrdered)));

            $variant = LineVariant::updateOrCreate(
                ['transit_line_id' => $lineIds[$rep['route']], 'direction' => $rep['dir'], 'headsign' => $rep['headsign'] ?: null],
                [
                    'origin' => $nameOf($first),
                    'destination' => $rep['headsign'] ?: $nameOf($last),
                    'origin_terminal_id' => $first && isset($parentOf[$first]) ? ($terminalIds[$parentOf[$first]] ?? null) : null,
                    'destination_terminal_id' => $last && isset($parentOf[$last]) ? ($terminalIds[$parentOf[$last]] ?? null) : null,
                    'route_geojson' => count($coords) > 1 ? ['type' => 'LineString', 'coordinates' => $coords] : null,
                ],
            );
            $variantIds[$key] = $variant->id;
            $this->stats['variants']++;

            $sync = [];
            $n = 0;
            foreach ($stopsOrdered as $sid) {
                if (isset($stopIds[$sid]) && ! isset($sync[$stopIds[$sid]])) {
                    $sync[$stopIds[$sid]] = ['sequence' => ++$n];
                }
            }
            $variant->stops()->sync($sync);
            $this->stats['route_stops'] += count($sync);
        }

        // 4) Horários: partida (1ª parada) de cada viagem, por calendário
        $fallback = ServiceCalendar::where('code', 'DU')->value('id');
        Schedule::where('source', $tag)->delete(); // a grade importada substitui a anterior da mesma fonte
        $rows = [];
        foreach ($trips as $tid => $t) {
            $calendarId = $calendarIds[$t['service']] ?? $fallback;
            if (! $calendarId || ! isset($firstDeparture[$tid], $variantIds[$t['key']])) {
                continue;
            }
            [$h, $m, $s] = array_map('intval', explode(':', $firstDeparture[$tid]['time']) + [0, 0, 0]);
            $time = sprintf('%02d:%02d:%02d', $h % 24, $m, $s); // GTFS permite 25:10 (após meia-noite)
            $rows[$variantIds[$t['key']].'|'.$calendarId.'|'.$time] = [
                'line_variant_id' => $variantIds[$t['key']], 'service_calendar_id' => $calendarId, 'departure_time' => $time,
                'source' => $tag, 'source_reference' => $tid, 'source_updated_at' => $updatedAt, 'validation_status' => 'pending',
                'is_demo' => false, 'created_at' => now(), 'updated_at' => now(),
            ];
        }
        foreach (array_chunk(array_values($rows), 500) as $chunk) {
            Schedule::insertOrIgnore($chunk);
        }
        $this->stats['schedules'] = count($rows);
    }
}
