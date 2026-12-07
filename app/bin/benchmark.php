<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
require __DIR__ . '/../vendor/autoload.php';
\Ilmu\Config::load($root . '/.env');
$storage = $root . '/storage';
$db = new \Ilmu\Infra\Db\Db($storage . '/db/app.sqlite');
$db->migrate(__DIR__ . '/../migrations');
$repo = new \Ilmu\Infra\Db\Repo($db->pdo());
$service = new \Ilmu\Services\BenchmarkService($repo);
$runs = $service->run(true);
foreach ($runs as $run) {
    $pct = fn ($n) => $run['n'] > 0 ? round($n / $run['n'] * 100) . '%' : '—';
    echo $run['label'] . ': n=' . $run['n'] . ' correct=' . $run['correct'] . ' (' . $pct($run['correct']) . ')'
        . ' wrong=' . $run['wrong'] . ' (' . $pct($run['wrong']) . ')'
        . ' review=' . $run['review'] . ' (' . $pct($run['review']) . ')'
        . ' ' . $run['ms'] . ' ms/photo' . PHP_EOL;
}
echo 'Benchmark runs stored. See /admin/benchmark.' . PHP_EOL;
