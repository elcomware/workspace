<?php

use Modules\Documents\Services\Commerce\LetterheadFields;
use Modules\Documents\Services\Commerce\LetterheadRenderer;

it('renders a printable A4 letterhead with a compact genuine brand block and fixed print footer', function () {
    $fields = LetterheadFields::parse(['organization' => 'Example Studio & Co', 'tagline' => 'Built for how you work', 'address' => '10 Example Avenue, Lomé', 'email' => 'contact@example.test', 'phone' => '+228 90 00 00 00', 'website' => 'https://example.test']);
    expect($fields)->not->toBeNull();
    $html = LetterheadRenderer::render($fields);
    expect($html)->toContain('@page{size:A4;margin:0}', 'height:297mm', 'margin-top:auto', 'Example Studio &amp; Co', 'Built for how you work', '10 Example Avenue, Lomé', 'contact@example.test', 'https://example.test')
        ->not->toContain('<script', '<img', '<iframe', '<form', '@import');
    expect(hash('sha256', $html))->toBe(LetterheadRenderer::TEMPLATE_FINGERPRINT)
        ->and(strlen($html))->toBeLessThanOrEqual(8192)
        ->and(json_encode($fields))->toBe('[]');
});

it('strictly validates bounded fields and safely escapes visible plain text', function () {
    $valid = ['organization' => 'Studio <Example>', 'tagline' => '<script>alert(1)</script>', 'email' => 'hello@example.test'];
    $fields = LetterheadFields::parse($valid);
    expect($fields)->not->toBeNull();
    $html = LetterheadRenderer::render($fields);
    expect($html)->toContain('Studio &lt;Example&gt;', '&lt;script&gt;alert(1)&lt;/script&gt;')->not->toContain('<script>');
    foreach ([['organization' => str_repeat('x', 101)], ['organization' => ''], ['tagline' => str_repeat('x', 101)], ['address' => str_repeat('x', 181)], ['address' => "one\ntwo"], ['email' => 'bad'], ['phone' => '123'], ['website' => 'javascript:alert(1)'], ['website' => 'https://u:p@example.test'], ['logo' => 'https://example.test/logo.svg'], ['color' => 'red'], ['html' => '<b>x</b>']] as $change) {
        expect(LetterheadFields::parse([...$valid, ...$change]))->toBeNull();
    }
    expect(LetterheadFields::parse(['organization' => 'Studio']))->not->toBeNull();
});
