<?php

/*
 * Modules never import each other, and core never imports a module: shared
 * data passes through the contracts in app/Contracts (see its README).
 *
 * The references that predate this rule are recorded in
 * module-isolation-baseline.json and are to be migrated, never added to.
 * Regenerate the baseline after removing some:
 *   MODULE_ISOLATION_WRITE_BASELINE=1 php artisan test --filter=ModuleIsolation
 */

const MODULE_ISOLATION_BASELINE = __DIR__.'/module-isolation-baseline.json';

/** @return list<string> "path => Modules\Other\Symbol", sorted and unique */
function crossModuleReferences(): array
{
    $root = dirname(__DIR__, 2);
    $found = [];

    $scan = function (string $dir, ?string $owner, string $pattern) use ($root, &$found): void {
        if (! is_dir($dir)) {
            return;
        }
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (! preg_match('/\.(php|tsx?)$/', $file->getFilename())) {
                continue;
            }
            // Wayfinder output: generated route helpers, not hand-written coupling.
            if (preg_match('#/resources/js/(actions|routes|wayfinder)/#', $file->getPathname())) {
                continue;
            }
            preg_match_all($pattern, (string) file_get_contents($file->getPathname()), $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                if ($match[1] !== $owner) {
                    $found[] = substr($file->getPathname(), strlen($root) + 1).' => '.$match[0];
                }
            }
        }
    };

    $php = '/(?<![\\w\\\\])Modules\\\\([A-Z][A-Za-z]+)\\\\[A-Za-z\\\\]+/';
    $js = '/Modules\/([A-Z][A-Za-z]+)\/[\w\/.-]+/';

    foreach (glob($root.'/Modules/*', GLOB_ONLYDIR) ?: [] as $moduleDir) {
        $module = basename($moduleDir);
        foreach (['app', 'routes', 'database', 'config'] as $part) {
            $scan($moduleDir.'/'.$part, $module, $php);
        }
        $scan($moduleDir.'/resources/js', $module, $js);
    }

    foreach (['app', 'routes', 'database', 'config', 'resources/js'] as $part) {
        $scan($root.'/'.$part, null, $part === 'resources/js' ? $js : $php);
    }

    $found = array_values(array_unique($found));
    sort($found);

    return $found;
}

it('adds no new references between modules or from core into a module', function () {
    $current = crossModuleReferences();

    if (getenv('MODULE_ISOLATION_WRITE_BASELINE')) {
        file_put_contents(MODULE_ISOLATION_BASELINE, json_encode($current, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
    }

    $baseline = json_decode((string) file_get_contents(MODULE_ISOLATION_BASELINE), true);

    expect(array_values(array_diff($current, $baseline)))->toBe(
        [],
        'A module references another module (or core references a module). Expose the data through a contract in app/Contracts instead.',
    );
});
