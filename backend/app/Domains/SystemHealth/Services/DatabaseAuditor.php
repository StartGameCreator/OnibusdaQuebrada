<?php

namespace App\Domains\SystemHealth\Services;

use App\Domains\SystemHealth\Support\Status;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use ReflectionClass;
use Throwable;

/**
 * Auditoria do banco em produção (ADR-061/062), exibida em Saúde do Sistema → Banco de dados.
 * Diferente de scripts/audit-db.py (leitura estática das migrações), esta confere o banco REAL:
 *   - padrão PostgreSQL, migrações pendentes e extensões necessárias (unaccent);
 *   - cada model: tabela existe, colunas de $fillable/casts/timestamps/soft delete existem e os tipos combinam
 *     (criptografado em texto, booleano em boolean, json/array em json ou texto);
 *   - índices únicos que os upserts exigem e chaves estrangeiras sem índice (o PostgreSQL não cria sozinho);
 *   - colunas smallint perto do limite (32767), tabelas com muitas linhas mortas, consultas presas,
 *     uso de conexões, taxa de cache e maiores tabelas.
 * Roda todo dia pelo agendador (db:audit) e quando o superadmin pede no painel. Resultado em cache e no log.
 */
class DatabaseAuditor
{
    public const CACHE_KEY = 'health:db-audit';

    /** Upserts do código: tabela → colunas do ON CONFLICT (precisam de índice único). */
    private const UPSERTS = [
        'advertising_impressions' => ['advertising_creative_id', 'placement', 'day'],
        'advertising_clicks' => ['advertising_creative_id', 'placement', 'day'],
        'news_article_views' => ['news_article_id', 'day'],
        'marketplace_clicks' => ['day', 'target'],
    ];

    private const TEXT_TYPES = ['text', 'varchar', 'bpchar', 'character varying', 'longtext', 'mediumtext', 'string'];

    private string $driver = '';

    public function latest(): ?array
    {
        return Cache::get(self::CACHE_KEY);
    }

    public function run(): array
    {
        $t0 = microtime(true);
        $this->driver = DB::connection()->getDriverName();
        $checks = [];
        foreach (['connection', 'migrations', 'extensions', 'models', 'upserts', 'foreignKeys', 'smallints', 'deadRows', 'longQueries', 'connections', 'cacheHit', 'biggest'] as $step) {
            try {
                array_push($checks, ...$this->{$step}());
            } catch (Throwable $e) {
                $checks[] = $this->c($step, 'Verificação "'.$step.'"', Status::UNKNOWN, 'falhou', mb_substr($e->getMessage(), 0, 300));
            }
        }
        $status = Status::worst(array_column($checks, 'status'));
        $result = [
            'status' => $status,
            'ran_at' => now()->toIso8601String(),
            'duration_ms' => (int) round((microtime(true) - $t0) * 1000),
            'driver' => $this->driver,
            'version' => $this->version(),
            'summary' => [
                'critical' => count(array_filter($checks, fn ($c) => $c['status'] === Status::CRITICAL)),
                'warning' => count(array_filter($checks, fn ($c) => $c['status'] === Status::WARNING)),
                'ok' => count(array_filter($checks, fn ($c) => $c['status'] === Status::OK)),
            ],
            'checks' => $checks,
        ];
        Cache::forever(self::CACHE_KEY, $result);

        // Vai para o log (aba Logs da Saúde do Sistema)
        $bad = array_values(array_filter($checks, fn ($c) => in_array($c['status'], [Status::WARNING, Status::CRITICAL], true)));
        $ctx = ['status' => $status, 'problemas' => array_map(fn ($c) => "{$c['label']}: {$c['value']}", $bad), 'duracao_ms' => $result['duration_ms']];
        match ($status) {
            Status::CRITICAL => Log::error('Auditoria do banco: problema crítico', $ctx),
            Status::WARNING => Log::warning('Auditoria do banco: pontos de atenção', $ctx),
            default => Log::info('Auditoria do banco: tudo certo', $ctx),
        };

        return $result;
    }

    private function c(string $key, string $label, string $status, string $value, string $detail = '', array $items = []): array
    {
        return ['key' => $key, 'label' => $label, 'status' => $status, 'value' => $value, 'detail' => $detail, 'items' => array_slice(array_values($items), 0, 200), 'items_total' => count($items)];
    }

    private function pg(): bool
    {
        return $this->driver === 'pgsql';
    }

    private function version(): string
    {
        try {
            return match ($this->driver) {
                'pgsql' => (string) DB::selectOne('show server_version')->server_version,
                'sqlite' => (string) DB::selectOne('select sqlite_version() as v')->v,
                default => (string) DB::selectOne('select version() as v')->v,
            };
        } catch (Throwable) {
            return '';
        }
    }

    // ------------------------------------------------------------------ verificações

    private function connection(): array
    {
        if (! $this->pg()) {
            return [$this->c('driver', 'Banco padrão (PostgreSQL)', Status::WARNING, $this->driver, 'O padrão do projeto é PostgreSQL (ADR-061). Ajuste DB_CONNECTION=pgsql no .env.')];
        }
        $major = (int) explode('.', $this->version())[0];

        return [$this->c('driver', 'Banco padrão (PostgreSQL)', $major >= 16 ? Status::OK : Status::WARNING, 'PostgreSQL '.$this->version(), $major >= 16 ? '' : 'Versão mínima recomendada: 16.')];
    }

    private function migrations(): array
    {
        $migrator = app('migrator');
        $files = array_keys($migrator->getMigrationFiles(database_path('migrations')));
        if (! $migrator->repositoryExists()) {
            return [$this->c('migrations', 'Migrações', Status::CRITICAL, 'tabela de migrações ausente', 'Rode php artisan migrate.')];
        }
        $ran = $migrator->getRepository()->getRan();
        $pending = array_values(array_diff($files, $ran));

        return [$this->c('migrations', 'Migrações', $pending ? Status::WARNING : Status::OK, $pending ? count($pending).' pendente(s)' : count($ran).' aplicadas',
            $pending ? 'Rode php artisan migrate --force (o deploy faz isso com backup antes).' : '', $pending)];
    }

    private function extensions(): array
    {
        if (! $this->pg()) {
            return [];
        }
        $have = array_column(DB::select('select extname from pg_extension'), 'extname');
        $missing = array_values(array_diff(['unaccent'], $have));

        return [$this->c('extensions', 'Extensões do PostgreSQL', $missing ? Status::CRITICAL : Status::OK, $missing ? 'faltando: '.implode(', ', $missing) : (implode(', ', array_diff($have, ['plpgsql'])) ?: 'ok'),
            $missing ? 'Sem unaccent as buscas de texto falham. Rode as migrações (000046) ou: CREATE EXTENSION unaccent;' : '')];
    }

    /** @return array<string, array<string, string>> tabela → [coluna => tipo] */
    private function columns(string $table): array
    {
        static $cache = [];

        return $cache[$table] ??= collect(Schema::getColumns($table))->mapWithKeys(fn ($c) => [$c['name'] => strtolower((string) ($c['type_name'] ?? $c['type'] ?? ''))])->all();
    }

    /** @return list<class-string<Model>> */
    private function modelClasses(): array
    {
        $out = [];
        foreach (glob(app_path('Domains/*/Models/*.php')) ?: [] as $file) {
            $rel = str_replace([app_path().DIRECTORY_SEPARATOR, '.php', DIRECTORY_SEPARATOR], ['', '', '\\'], $file);
            $cls = 'App\\'.$rel;
            if (class_exists($cls) && is_subclass_of($cls, Model::class) && ! (new ReflectionClass($cls))->isAbstract()) {
                $out[] = $cls;
            }
        }

        return $out;
    }

    private function models(): array
    {
        $schema = [];
        $types = [];
        $classes = $this->modelClasses();
        foreach ($classes as $cls) {
            /** @var Model $m */
            $m = new $cls;
            $table = $m->getTable();
            $short = class_basename($cls);
            if (! Schema::hasTable($table)) {
                $schema[] = "{$short}: tabela {$table} não existe";

                continue;
            }
            $cols = $this->columns($table);
            $need = array_filter([
                ...array_map(fn ($c) => [$c, 'em $fillable'], $m->getFillable()),
                ...array_map(fn ($c) => [$c, 'nos casts'], array_keys($m->getCasts())),
                $m->usesTimestamps() && $m->getCreatedAtColumn() ? [$m->getCreatedAtColumn(), 'de timestamps'] : null,
                $m->usesTimestamps() && $m->getUpdatedAtColumn() ? [$m->getUpdatedAtColumn(), 'de timestamps'] : null,
                in_array(SoftDeletes::class, class_uses_recursive($cls), true) ? [$m->getDeletedAtColumn(), 'de soft delete'] : null,
            ]);
            foreach ($need as [$col, $why]) {
                if (! isset($cols[$col])) {
                    $schema[] = "{$short}: coluna {$table}.{$col} ({$why}) não existe";
                }
            }
            if (! $this->pg()) {
                continue;
            }
            foreach ($m->getCasts() as $col => $cast) {
                $t = $cols[$col] ?? null;
                $cast = strtolower(explode(':', (string) $cast)[0] === 'encrypted' ? 'encrypted' : (string) $cast);
                if ($t === null) {
                    continue;
                }
                $bad = match (true) {
                    str_starts_with($cast, 'encrypted') => ! in_array($t, self::TEXT_TYPES, true) ? 'criptografado precisa de coluna texto' : null,
                    in_array($cast, ['bool', 'boolean'], true) => $t !== 'bool' && $t !== 'boolean' ? 'cast booleano em coluna não booleana' : null,
                    in_array($cast, ['array', 'json', 'object', 'collection'], true) || str_starts_with($cast, 'asarrayobject') || str_starts_with($cast, 'ascollection')
                        => ! in_array($t, ['json', 'jsonb', ...self::TEXT_TYPES], true) ? 'cast json em coluna que não é json/texto' : null,
                    default => null,
                };
                if ($bad) {
                    $types[] = "{$short}: {$table}.{$col} ({$t}) — {$bad}";
                }
            }
        }

        return [
            $this->c('models', 'Models × tabelas', $schema ? Status::CRITICAL : Status::OK, $schema ? count($schema).' problema(s)' : count($classes).' models conferidos',
                $schema ? 'Coluna ausente faz a gravação falhar. Confira se falta migração.' : 'Tabelas, colunas de $fillable, casts, timestamps e soft delete existem.', $schema),
            ...($this->pg() ? [$this->c('casts', 'Tipos das colunas × casts', $types ? Status::CRITICAL : Status::OK, $types ? count($types).' divergência(s)' : 'ok',
                $types ? 'O PostgreSQL recusa o valor quando o tipo não combina.' : 'Criptografados em texto, booleanos em boolean, json em json/texto.', $types)] : []),
        ];
    }

    /** @return list<array{columns: list<string>, unique: bool, primary: bool}> */
    private function indexes(string $table): array
    {
        return array_map(fn ($i) => ['columns' => array_map('strval', $i['columns']), 'unique' => (bool) $i['unique'], 'primary' => (bool) $i['primary']], Schema::getIndexes($table));
    }

    private function upserts(): array
    {
        $missing = [];
        foreach (self::UPSERTS as $table => $cols) {
            if (! Schema::hasTable($table)) {
                $missing[] = "{$table}: tabela não existe";

                continue;
            }
            $ok = collect($this->indexes($table))->contains(fn ($i) => ($i['unique'] || $i['primary']) && collect($i['columns'])->sort()->values()->all() === collect($cols)->sort()->values()->all());
            if (! $ok) {
                $missing[] = "{$table} (".implode(', ', $cols).')';
            }
        }

        return [$this->c('upserts', 'Índices únicos dos contadores', $missing ? Status::CRITICAL : Status::OK, $missing ? count($missing).' faltando' : count(self::UPSERTS).' ok',
            $missing ? 'Sem o índice único, os contadores de visualizações e cliques dão erro no PostgreSQL.' : 'Visualizações de notícias, impressões e cliques de anúncios e cliques do marketplace.', $missing)];
    }

    /** @return list<string> */
    private function tables(): array
    {
        $schema = $this->pg() ? (DB::selectOne('select current_schema() as s')->s ?? 'public') : null;

        return collect(Schema::getTables())->filter(fn ($t) => ! $schema || ($t['schema'] ?? $schema) === $schema)->pluck('name')->all();
    }

    private function foreignKeys(): array
    {
        if (! $this->pg()) {
            return [];
        }
        $without = [];
        $total = 0;
        foreach ($this->tables() as $table) {
            $idx = $this->indexes($table);
            foreach (Schema::getForeignKeys($table) as $fk) {
                $total++;
                $cols = array_map('strval', $fk['columns']);
                $covered = collect($idx)->contains(fn ($i) => array_slice($i['columns'], 0, count($cols)) === $cols);
                if (! $covered) {
                    $without[] = "{$table}.".implode(',', $cols)." → {$fk['foreign_table']}";
                }
            }
        }

        return [$this->c('fk_indexes', 'Chaves estrangeiras com índice', $without ? Status::WARNING : Status::OK, $without ? count($without)." de {$total} sem índice" : "{$total} ok",
            $without ? 'O PostgreSQL não indexa chave estrangeira sozinho: buscas por esses campos e exclusões em cascata ficam lentas. A migração 000047 cria os que faltam; rode php artisan migrate.' : 'Toda chave estrangeira tem índice.', $without)];
    }

    private function smallints(): array
    {
        if (! $this->pg()) {
            return [];
        }
        $rows = DB::select("select table_name, column_name from information_schema.columns where table_schema = current_schema() and data_type = 'smallint'");
        $near = [];
        foreach ($rows as $r) {
            $max = DB::table($r->table_name)->max($r->column_name);
            if ($max !== null && (int) $max >= 30000) {
                $near[] = "{$r->table_name}.{$r->column_name}: maior valor {$max} (limite 32767)";
            }
        }

        return [$this->c('smallint', 'Colunas pequenas perto do limite', $near ? Status::WARNING : Status::OK, $near ? count($near).' perto do limite' : count($rows).' colunas ok',
            $near ? 'Valores acima de 32767 dão erro. Aumente a coluna para integer numa migração.' : 'Nenhuma coluna smallint passou de 30000.', $near)];
    }

    private function deadRows(): array
    {
        if (! $this->pg()) {
            return [];
        }
        $rows = DB::select('select relname, n_live_tup, n_dead_tup, last_autovacuum from pg_stat_user_tables where n_dead_tup > 10000 and n_dead_tup > n_live_tup * 0.2 order by n_dead_tup desc limit 20');
        $items = array_map(fn ($r) => "{$r->relname}: {$r->n_dead_tup} linhas mortas para {$r->n_live_tup} vivas (último autovacuum: ".($r->last_autovacuum ?? 'nunca').')', $rows);

        return [$this->c('vacuum', 'Limpeza automática (autovacuum)', $items ? Status::WARNING : Status::OK, $items ? count($items).' tabela(s) acumulando' : 'em dia',
            $items ? 'Tabelas com muitas linhas mortas ficam lentas. Confira se o autovacuum está ligado ou rode VACUUM ANALYZE nelas.' : '', $items)];
    }

    private function longQueries(): array
    {
        if (! $this->pg()) {
            return [];
        }
        $rows = DB::select("select pid, state, extract(epoch from (now() - query_start))::int as secs, left(regexp_replace(query, '\\s+', ' ', 'g'), 160) as q from pg_stat_activity where datname = current_database() and pid <> pg_backend_pid() and state <> 'idle' and query_start < now() - interval '60 seconds' order by query_start limit 20");
        $items = array_map(fn ($r) => "pid {$r->pid} · {$r->secs} s · {$r->state} · {$r->q}", $rows);

        return [$this->c('long_queries', 'Consultas demoradas (mais de 1 min)', $items ? Status::WARNING : Status::OK, $items ? count($items).' em andamento' : 'nenhuma',
            $items ? 'Consulta presa segura conexões e travas. Se não for uma tarefa esperada, encerre com SELECT pg_cancel_backend(pid).' : '', $items)];
    }

    private function connections(): array
    {
        if (! $this->pg()) {
            return [];
        }
        $used = (int) DB::selectOne('select count(*) as n from pg_stat_activity')->n;
        $max = (int) DB::selectOne('show max_connections')->max_connections;
        $pct = $max ? $used / $max * 100 : 0;

        return [$this->c('connections', 'Conexões abertas', Status::threshold($pct, [70, 90]), "{$used} de {$max}", 'Perto do limite, novas requisições recebem erro. Reveja PHP-FPM/Horizon ou use PgBouncer.')];
    }

    private function cacheHit(): array
    {
        if (! $this->pg()) {
            return [];
        }
        $r = DB::selectOne('select sum(blks_hit) as hit, sum(blks_read) as rd from pg_stat_database where datname = current_database()');
        $hit = (float) $r->hit;
        $rd = (float) $r->rd;
        if ($hit + $rd < 10000) {
            return [$this->c('cache_hit', 'Leituras vindas da memória', Status::INFO, 'pouco uso ainda', 'A taxa fica significativa depois de algum uso.')];
        }
        $ratio = $hit / ($hit + $rd) * 100;

        return [$this->c('cache_hit', 'Leituras vindas da memória', $ratio >= 95 ? Status::OK : ($ratio >= 85 ? Status::WARNING : Status::CRITICAL), number_format($ratio, 1, ',', '.').'%',
            $ratio >= 95 ? '' : 'O banco está lendo muito do disco. Aumente shared_buffers ou a memória da VPS.')];
    }

    private function biggest(): array
    {
        if (! $this->pg()) {
            return [];
        }
        $rows = DB::select('select relname, pg_total_relation_size(relid) as bytes, n_live_tup from pg_stat_user_tables order by pg_total_relation_size(relid) desc limit 10');
        $total = (int) DB::selectOne('select pg_database_size(current_database()) as s')->s;
        $items = array_map(fn ($r) => "{$r->relname}: ".$this->bytes((int) $r->bytes)." · ~{$r->n_live_tup} linhas", $rows);

        return [$this->c('sizes', 'Maiores tabelas', Status::INFO, 'banco com '.$this->bytes($total), '', $items)];
    }

    private function bytes(int $b): string
    {
        $u = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        $v = (float) $b;
        while ($v >= 1024 && $i < 4) {
            $v /= 1024;
            $i++;
        }

        return number_format($v, $i ? 1 : 0, ',', '.').' '.$u[$i];
    }
}
