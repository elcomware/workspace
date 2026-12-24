<?php

it('keeps the public print target inside the Inertia application root and uses one letterhead stylesheet', function () {
    $global = file_get_contents(resource_path('css/public-site.css'));
    $letter = file_get_contents(resource_path('css/site/letterhead.css'));
    $stage = file_get_contents(resource_path('css/site/stages.css'));
    $component = file_get_contents(resource_path('js/pages/site/letterhead.tsx'));

    expect($global)->toContain("@import './site/letterhead.css';")
        ->not->toContain('Modules/Documents/resources/css/letterhead.css');
    expect($component)->not->toContain("import './letterhead.css'");
    expect($letter)->toContain(':has(> #main:has(.letterhead)) > :not(#main)')
        ->not->toContain('body:has(.letterhead) > :not(#main)');
    expect($stage)->toContain(':has(> #main:has(.stage-tool)) > :not(#main)', '@page ew-stage')
        ->not->toContain('body:has(.stage-tool) > :not(main)');
});
