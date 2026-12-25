<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

it('uses distinct named limits for the public contact and careers forms', function () {
    expect(Route::getRoutes()->getByName('site.brief')->gatherMiddleware())
        ->toContain('throttle:public-contact')
        ->and(Route::getRoutes()->getByName('site.fixed-request')->gatherMiddleware())
        ->toContain('throttle:public-contact')
        ->and(Route::getRoutes()->getByName('site.apply')->gatherMiddleware())
        ->toContain('throttle:public-careers');
});

it('registers both short and sustained submission budgets', function () {
    $request = Request::create('/en/contact');
    foreach (['public-contact', 'public-careers'] as $form) {
        $policy = RateLimiter::limiter($form);
        expect($policy)->not->toBeNull();
        $limits = $policy($request);
        expect($limits)->toHaveCount(2)
            ->and($limits[0]->maxAttempts)->toBe(10)
            ->and($limits[1]->maxAttempts)->toBe(40)
            ->and($limits[0]->decaySeconds)->toBe(60)
            ->and($limits[1]->decaySeconds)->toBe(3600)
            ->and($limits[0]->key)->not->toBe($limits[1]->key);
    }
});
