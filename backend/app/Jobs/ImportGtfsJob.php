<?php

namespace App\Jobs;

use App\Domains\Administration\Models\ImportRun;
use App\Domains\Administration\Services\AuditLogger;
use App\Integrations\GTFS\GtfsImporter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Processa um GTFS enviado pelo painel, fora da requisição web. */
class ImportGtfsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 1800;

    public int $tries = 1;

    public function __construct(public readonly int $importRunId, public readonly int $municipalityId) {}

    public function handle(GtfsImporter $importer, AuditLogger $audit): void
    {
        $run = ImportRun::findOrFail($this->importRunId);
        $run->update(['status' => 'running', 'started_at' => now()]);

        try {
            $result = $importer->import(Storage::disk('local')->path($run->file_path), $run->source, $this->municipalityId, $run->company_id);
            $run->update(['status' => 'done', 'stats' => $result['stats'], 'warnings' => $result['warnings'], 'finished_at' => now()]);
            $audit->log('import.gtfs.done', $run, $result['stats'], $run->created_by);
        } catch (Throwable $e) {
            report($e);
            $run->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 2000), 'finished_at' => now()]);
        } finally {
            Storage::disk('local')->delete($run->file_path);
        }
    }
}
