<?php

use App\Support\Security\VirusScanner;

/** Antivírus (ADR-071): protocolo INSTREAM contra um clamd falso com socket de verdade. */
return [
    'antivirus_respostas_do_clamd' => function () {
        $f = [];
        VirusScanner::parse("stream: OK\0")['status'] === 'clean' || $f[] = 'OK';
        $i = VirusScanner::parse("stream: Eicar-Test-Signature FOUND\0");
        $i['status'] === 'infected' && $i['signature'] === 'Eicar-Test-Signature' || $f[] = 'FOUND';
        try {
            VirusScanner::parse('INSTREAM size limit exceeded. ERROR');
            $f[] = 'erro do clamd devia virar exceção';
        } catch (RuntimeException) {
        }
        (new VirusScanner(''))->scanFile(__FILE__)['status'] === 'skipped' || $f[] = 'desligado';

        return $f;
    },
    'antivirus_protocolo_instream' => function () {
        if (! function_exists('proc_open') || ! in_array('unix', stream_get_transports(), true)) {
            return []; // ambiente sem socket unix: só o parser é testado
        }
        $f = [];
        $sock = sys_get_temp_dir().'/fake-clamd-'.getmypid().'.sock';
        $proc = proc_open([PHP_BINARY, __DIR__.'/fixtures/fake_clamd.php', $sock, '200000'], [], $pipes);
        for ($t = 0; $t < 50 && ! file_exists($sock.'.ready'); $t++) {
            usleep(100000);
        }
        $scanner = new VirusScanner('unix://'.$sock, 5.0, 1000); // pedaços pequenos para testar vários quadros
        try {
            $scanner->ping() || $f[] = 'PING';
            $clean = tempnam(sys_get_temp_dir(), 'av');
            file_put_contents($clean, str_repeat('medidas 1800 x 600 ', 300));
            $scanner->scanFile($clean)['status'] === 'clean' || $f[] = 'arquivo limpo';
            $bad = tempnam(sys_get_temp_dir(), 'av');
            file_put_contents($bad, str_repeat('x', 2500).'EICAR'.str_repeat('y', 10));
            $scanner->scanFile($bad)['status'] === 'infected' || $f[] = 'arquivo infectado (marcador no 3º quadro)';
            $big = tempnam(sys_get_temp_dir(), 'av');
            file_put_contents($big, str_repeat('z', 250000));
            try {
                $scanner->scanFile($big);
                $f[] = 'limite do clamd devia dar erro (falha fechada)';
            } catch (RuntimeException) {
            }
            @unlink($clean);
            @unlink($bad);
            @unlink($big);
        } finally {
            proc_terminate($proc);
            proc_close($proc);
            @unlink($sock);
            @unlink($sock.'.ready');
        }
        try {
            (new VirusScanner('unix:///tmp/nao-existe-clamd.sock', 1.0))->scanFile(__FILE__);
            $f[] = 'antivírus fora do ar devia recusar';
        } catch (RuntimeException) {
        }

        return $f;
    },
    'turn_credenciais_temporarias' => function () {
        $f = [];
        // conta à mão: usuário "1700003600:42"; senha = base64(HMAC-SHA1("segredo", usuário))
        $c = \App\Support\Security\TurnCredentials::make('segredo', '42', 3600, 1700000000);
        $c['username'] === '1700003600:42' || $f[] = 'usuário';
        $c['credential'] === base64_encode(hash_hmac('sha1', '1700003600:42', 'segredo', true)) || $f[] = 'senha';
        $s = \App\Support\Security\TurnCredentials::iceServers(['stun' => 'stun:x', 'turn_url' => 'turn:t:3478, turns:t:5349', 'turn_secret' => 'k', 'turn_ttl' => 60], '7', 100);
        count($s) === 2 && $s[1]['urls'] === ['turn:t:3478', 'turns:t:5349'] && $s[1]['username'] === '160:7' || $f[] = 'lista ICE';
        count(\App\Support\Security\TurnCredentials::iceServers(['stun' => 'stun:x', 'turn_url' => ''], '7', 100)) === 1 || $f[] = 'sem TURN só STUN';

        return $f;
    },
];
