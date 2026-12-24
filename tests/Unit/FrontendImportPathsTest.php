<?php

it('uses shallow local imports and canonical aliases for distant frontend imports', function () {
    $root = dirname(__DIR__, 2);
    $directories = [$root.'/resources/js', $root.'/resources/css', ...(glob($root.'/Modules/*/resources/js', GLOB_ONLYDIR) ?: []), ...(glob($root.'/Modules/*/resources/css', GLOB_ONLYDIR) ?: [])];
    $violations = [];
    $pattern = <<<'REGEX'
~(?:\b(?:from|import)\s*(?:\(\s*)?|@import\s*)['"]((?:\.\./){3,}[^'"]+)['"]~
REGEX;
    foreach ($directories as $directory) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            if (! preg_match('/\.(?:tsx?|css)$/', $file->getFilename()) || preg_match('#/resources/js/(actions|routes|wayfinder)/#', $file->getPathname())) {
                continue;
            }
            preg_match_all($pattern, (string) file_get_contents($file->getPathname()), $matches);
            foreach ($matches[1] as $import) {
                $violations[] = substr($file->getPathname(), strlen($root) + 1).' => '.$import;
            }
        }
    }
    sort($violations);

    expect($violations)->toBe([], 'Use @/ for shared JS, @styles/ for shared CSS, or @Modules/<own module>/resources/css/ for module styles.');
});
