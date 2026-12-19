<?php
/**
 * Self-test dos motores do Marceneiros sem Composer nem Laravel (os motores são PHP puro).
 * Uso: php scripts/marcenaria-selftest.php      — sai com código 1 se algo falhar.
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

use App\Domains\Marcenaria\Engine\ParametricEngine;
use Tests\Marcenaria\ReferenceCheck;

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

echo "Motor paramétrico — projetos de referência\n";
foreach (require $root.'/tests/Marcenaria/reference_projects.php' as $name => $case) {
    $res = (new ParametricEngine)->build($case['modules'], $case['rules'] ?? []);
    $report($name, ReferenceCheck::check($res, $case['expect']));
}

$m = [['template' => 'wardrobe', 'params' => ['width' => 1800, 'height' => 2400, 'depth' => 580]]];
$h1 = (new ParametricEngine)->build($m)['hash'];
$h2 = (new ParametricEngine)->build($m)['hash'];
$m[0]['params']['width'] = 1801;
$h3 = (new ParametricEngine)->build($m)['hash'];
$report('determinismo do hash', $h1 === $h2 && $h1 !== $h3 ? [] : ['hash não é determinístico ou não muda com a entrada']);

foreach (glob($root.'/tests/Marcenaria/*_cases.php') as $file) {
    foreach (require $file as $name => $fn) {
        $report($name, $fn());
    }
}

echo "\n{$ok} ok, {$bad} com falha\n";
exit($bad ? 1 : 0);
