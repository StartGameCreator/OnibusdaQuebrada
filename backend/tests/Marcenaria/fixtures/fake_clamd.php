<?php

// clamd falso para o self-test: implementa INSTREAM e PING. Se o conteúdo tiver "EICAR", acusa.
[$_, $sockPath, $max] = $argv + [null, null, '1000000'];
@unlink($sockPath);
$srv = stream_socket_server('unix://'.$sockPath, $e, $s);
file_put_contents($sockPath.'.ready', '1');
for ($n = 0; $n < 4; $n++) {
    $c = @stream_socket_accept($srv, 10);
    if (! $c) {
        break;
    }
    $cmd = '';
    while (! str_ends_with($cmd, "\0")) {
        $cmd .= fread($c, 1);
    }
    if ($cmd === "zPING\0") {
        fwrite($c, "PONG\0");
        fclose($c);

        continue;
    }
    $data = '';
    while (true) {
        $len = unpack('N', fread($c, 4))[1];
        if ($len === 0) {
            break;
        }
        $chunk = '';
        while (strlen($chunk) < $len) {
            $chunk .= fread($c, $len - strlen($chunk));
        }
        $data .= $chunk;
    }
    if (strlen($data) > (int) $max) {
        fwrite($c, "INSTREAM size limit exceeded. ERROR\0");
    } elseif (str_contains($data, 'EICAR')) {
        fwrite($c, "stream: Eicar-Test-Signature FOUND\0");
    } else {
        fwrite($c, "stream: OK\0");
    }
    fclose($c);
}
