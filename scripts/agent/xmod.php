<?php

// Print current cross-module references, grouped by importing module -> imported module.
require __DIR__.'/../../vendor/autoload.php';
$root = __DIR__.'/../..';
$found = [];
$scan = function ($dir, $owner, $pattern) use ($root, &$found) {
    if (! is_dir($dir)) {
        return;
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
        if (! preg_match('/\.(php|tsx?)$/', $f->getFilename())) {
            continue;
        }
        if (preg_match('#/resources/js/(actions|routes|wayfinder)/#', $f->getPathname())) {
            continue;
        }
        preg_match_all($pattern, file_get_contents($f->getPathname()), $m, PREG_SET_ORDER);
        foreach ($m as $x) {
            if ($x[1] !== $owner) {
                $found[substr($f->getPathname(), strlen($root) + 1).' => '.$x[0]] = 1;
            }
        }
    }
};
$php = '/(?<![\\w\\\\])Modules\\\\([A-Z][A-Za-z]+)\\\\[A-Za-z\\\\]+/';
$js = '/Modules\/([A-Z][A-Za-z]+)\/[\w\/.-]+/';
foreach (glob($root.'/Modules/*', GLOB_ONLYDIR) as $d) {
    $mod = basename($d);
    foreach (['app', 'routes', 'database', 'config'] as $p) {
        $scan("$d/$p", $mod, $php);
    }$scan("$d/resources/js", $mod, $js);
}
foreach (['app', 'routes', 'database', 'config', 'resources/js'] as $p) {
    $scan("$root/$p", null, $p === 'resources/js' ? $js : $php);
}
$keys = array_keys($found);
echo count($keys)," refs\n";
$g = [];
foreach ($keys as $k) {
    [$file,$sym] = explode(' => ', $k);
    $from = str_starts_with($file, 'Modules/') ? explode('/', $file)[1] : 'CORE';
    preg_match('/Modules\\\\(\w+)\\\\(.*)/', $sym, $mm);
    $g["$from -> ".($mm[1] ?? $sym)][] = $mm[2] ?? '';
}
ksort($g);
foreach ($g as $k => $v) {
    $c = array_count_values($v);
    arsort($c);
    echo str_pad($k, 32),count($v),'  ',implode(', ', array_slice(array_map(fn ($a, $b) => "$a($b)", array_keys($c), $c), 0, 6)),"\n";
}
