<?php

namespace App\Console\Commands;

/** Resumo das importações de horários no terminal. */
trait PrintsTimetableResult
{
    /** @param array{stats: array<string, int>, warnings: list<string>} $result */
    private function printResult(array $result): void
    {
        $labels = ['companies_new' => 'Empresas novas', 'lines_new' => 'Linhas novas', 'lines_updated' => 'Linhas atualizadas', 'schedules' => 'Partidas'];
        $this->table(['Item', 'Quantidade'], collect($result['stats'])->map(fn ($v, $k) => [$labels[$k], $v])->values()->all());
        foreach ($result['warnings'] as $w) {
            $this->warn($w);
        }
        $this->info('Importação concluída. Os dados entram como "aguardando validação" até conferência no painel.');
    }
}
