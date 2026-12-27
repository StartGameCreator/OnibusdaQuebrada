<?php
/**
 * Self-test dos motores do Delivery Food da Quebrada (ADR-107) sem Composer nem Laravel (os motores são PHP puro).
 * Uso: php scripts/delivery-selftest.php      — sai com código 1 se algo falhar.
 */
$root = dirname(__DIR__).'/backend';
spl_autoload_register(function (string $cls) use ($root) {
    $map = ['App\\' => $root.'/app/', 'Tests\\' => $root.'/tests/'];
    foreach ($map as $prefix => $dir) {
        if (str_starts_with($cls, $prefix)) {
            $f = $dir.str_replace('\\', '/', substr($cls, strlen($prefix))).'.php';
            if (is_file($f)) {
                require $f;
            }
        }
    }
});

$ok = 0;
$bad = 0;
$report = function (string $name, array $fails) use (&$ok, &$bad) {
    if ($fails) {
        $bad++;
        echo "✗ {$name}\n   - ".implode("\n   - ", $fails)."\n";
    } else {
        $ok++;
        echo "✓ {$name}\n";
    }
};

foreach (glob($root.'/tests/Delivery/*_cases.php') as $file) {
    foreach (require $file as $name => $fn) {
        $report($name, $fn());
    }
}

echo "\n{$ok} ok, {$bad} com falha\n";
exit($bad ? 1 : 0);
