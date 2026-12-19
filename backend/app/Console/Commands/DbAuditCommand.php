<?php

namespace App\Console\Commands;

use App\Domains\SystemHealth\Services\DatabaseAuditor;
use Illuminate\Console\Command;

/** php artisan db:audit — auditoria do banco real (Saúde do Sistema → Banco de dados). */
class DbAuditCommand extends Command
{
    protected $signature = 'db:audit {--json : Saída em JSON}';

    protected $description = 'Confere o banco (PostgreSQL) contra o código: migrações, models, tipos, índices e saúde do servidor de banco';

    public function handle(DatabaseAuditor $auditor): int
    {
        $r = $auditor->run();
        if ($this->option('json')) {
            $this->line(json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            return $r['status'] === 'critical' ? self::FAILURE : self::SUCCESS;
        }
        $this->info("Banco: {$r['driver']} {$r['version']} · estado: {$r['status']} · {$r['duration_ms']} ms");
        foreach ($r['checks'] as $c) {
            $line = sprintf('[%s] %s: %s', strtoupper($c['status']), $c['label'], $c['value']);
            in_array($c['status'], ['critical', 'warning'], true) ? $this->warn($line) : $this->line($line);
            foreach (array_slice($c['items'], 0, 10) as $i) {
                $this->line('    - '.$i);
            }
        }

        return $r['status'] === 'critical' ? self::FAILURE : self::SUCCESS;
    }
}
