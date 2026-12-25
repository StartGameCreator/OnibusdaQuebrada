<?php

namespace Tests\Unit;

use Tests\TestCase;

/** Toda fila usada por um job precisa ter um supervisor do Horizon que a leia. */
class HorizonQueuesTest extends TestCase
{
    public function test_horizon_reads_every_queue_used_by_jobs(): void
    {
        $read = collect(config('horizon.defaults'))->pluck('queue')->flatten()->unique()->all();

        $used = ['default'];
        foreach (glob(app_path('{Jobs,Domains/*/Jobs}/*.php'), GLOB_BRACE) as $file) {
            if (preg_match_all("/onQueue\\('([a-z_-]+)'\\)/", (string) file_get_contents($file), $m)) {
                array_push($used, ...$m[1]);
            }
        }

        foreach (array_unique($used) as $queue) {
            $this->assertContains($queue, $read, "A fila \"$queue\" não tem supervisor no config/horizon.php");
        }
    }
}
