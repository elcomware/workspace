<?php

use Illuminate\Support\Facades\File;

it('ships English and French for the words on the T15 screens', function () {
    $root = base_path();
    $paths = [
        $root.'/Modules/Access/resources/js/Pages/access/entities.tsx',
        $root.'/Modules/Access/resources/js/Pages/access/numbering.tsx',
        $root.'/Modules/Portal/resources/js/Components/ClientShell.tsx',
        $root.'/resources/js/components/workspace/staff-navigation.ts',
        $root.'/resources/js/components/workspace/workspace-shell.tsx',
        $root.'/resources/js/components/user-menu-content.tsx',
        ...(glob($root.'/Modules/Access/resources/js/Components/access/*.{ts,tsx}', GLOB_BRACE) ?: []),
        ...(glob($root.'/Modules/Jurisdictions/resources/js/Components/jurisdictions/*.{ts,tsx}', GLOB_BRACE) ?: []),
        $root.'/Modules/Jurisdictions/resources/js/Pages/jurisdictions/index.tsx',
    ];
    $en = File::json(lang_path('en.json'));
    $fr = File::json(lang_path('fr.json'));
    $missing = [];
    $count = 0;

    foreach ($paths as $path) {
        preg_match_all(<<<'REGEX'
/(?<![\w.])(?:t|tc|msg)\(\s*(?:"((?:\\.|[^"\\])*)"|'((?:\\.|[^'\\])*)')/
REGEX, File::get($path), $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);

        foreach ($matches as [, $doubleQuoted, $singleQuoted]) {
            $key = $doubleQuoted !== null
                ? json_decode('"'.$doubleQuoted.'"', true, flags: JSON_THROW_ON_ERROR)
                : str_replace(["\\'", '\\\\'], ["'", '\\'], $singleQuoted ?? '');
            $count++;
            if (! is_string($key) || ! isset($en[$key], $fr[$key]) || $en[$key] === '' || $fr[$key] === '') {
                $missing[] = basename($path).': '.(is_string($key) ? $key : '[invalid key]');
            }
        }
    }

    expect($count)->toBeGreaterThan(100);
    expect($missing)->toBe([]);
    expect(array_keys($fr))->toBe(array_keys($en));
});
