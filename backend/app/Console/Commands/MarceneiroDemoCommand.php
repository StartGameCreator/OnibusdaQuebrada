<?php

namespace App\Console\Commands;

use App\Domains\Marcenaria\Erp\DemoCompany;
use Illuminate\Console\Command;

/**
 * Empresa demonstrativa fictícia do ERP (ADR-084). Fora de produção roda direto; em produção só com
 * --allow-production (a vitrine fica em rascunho, fora do marketplace). As pessoas fictícias não entram no sistema:
 * ligue contas reais do ecossistema com --member=email:papel (repetível) e --customer=email.
 *
 * Exemplos:
 *   php artisan marceneiro:demo --member=voce@gmail.com:owner --customer=outra@gmail.com
 *   php artisan marceneiro:demo --attach --member=montador@gmail.com:assembler
 *   php artisan marceneiro:demo --remove
 */
class MarceneiroDemoCommand extends Command
{
    protected $signature = 'marceneiro:demo {--remove : Apaga a empresa demo e as pessoas fictícias}
        {--fresh : Apaga e cria de novo}
        {--attach : Só liga contas reais à demo que já existe}
        {--member=* : Conta real que entra na demo, como email:papel (owner, manager, salesperson, cashier, cutting_operator, assembler, driver, finance…)}
        {--customer= : Conta real que vira a cliente da cozinha (para testar o portal do cliente)}
        {--allow-production : Permite criar em produção (em rascunho, fora do marketplace)}
        {--publish : Publica a vitrine demo no marketplace (nunca em produção)}';

    protected $description = 'Cria, liga contas ou remove a Marcenaria Exemplo (demo) com dados fictícios do ERP';

    public function handle(DemoCompany $demo): int
    {
        if ($this->option('remove') || $this->option('fresh')) {
            $r = $demo->remove();
            $this->info("Removido: {$r['workshops']} empresa(s) demo e {$r['users']} pessoa(s) fictícia(s).");
            if ($this->option('remove')) {
                return self::SUCCESS;
            }
        }
        $members = [];
        foreach ((array) $this->option('member') as $m) {
            [$email, $role] = array_pad(explode(':', (string) $m, 2), 2, 'owner');
            $members[trim($email)] = trim($role) ?: 'owner';
        }
        if ($this->option('attach')) {
            $w = $demo->find() ?? null;
            if (! $w) {
                $this->error('A empresa demo ainda não existe.');

                return self::FAILURE;
            }
            foreach ($demo->attach($w->id, $members, $this->option('customer')) as $l) {
                $this->line("  · {$l}");
            }

            return self::SUCCESS;
        }
        if (app()->isProduction() && ! $this->option('allow-production')) {
            $this->error('Em produção, use --allow-production (a empresa demo fica em rascunho e fora do marketplace).');

            return self::FAILURE;
        }
        if ($demo->find()) {
            $this->error('A empresa demo já existe. Use --fresh para recriar, --attach para ligar contas ou --remove para apagar.');

            return self::FAILURE;
        }
        $this->info('Criando a Marcenaria Exemplo (demo)…');
        $r = $demo->build($this->option('publish') && ! app()->isProduction());
        $this->newLine();
        $this->info("Empresa demo #{$r['workshop_id']} criada. Painel: /painel/{$r['workshop_id']}");
        foreach ($r['created'] as $c) {
            $this->line("  ✓ {$c}");
        }
        foreach ($r['warnings'] as $w) {
            $this->warn("  ! {$w}");
        }
        foreach ($demo->attach($r['workshop_id'], $members, $this->option('customer')) as $l) {
            $this->line("  · {$l}");
        }
        if (! $members) {
            $this->warn('Nenhuma conta real ligada. Para entrar: php artisan marceneiro:demo --attach --member=seu@email:owner');
        }
        $this->line('Pessoas fictícias (sem acesso, só dados): '.implode(', ', array_column($r['people'], 'name')).'.');
        $this->line('Tudo é fictício: nenhum pagamento real, nenhum documento fiscal. Para apagar: php artisan marceneiro:demo --remove');

        return $r['warnings'] ? self::FAILURE : self::SUCCESS;
    }
}
