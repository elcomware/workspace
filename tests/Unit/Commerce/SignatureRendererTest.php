<?php

use Modules\Documents\Services\Commerce\SignatureFields;
use Modules\Documents\Services\Commerce\SignatureRenderer;

it('renders only bounded escaped fields into a fixed email table with safe contact links', function () {
    $fields = SignatureFields::parse(['name' => 'Élodie <Admin>', 'organization' => 'Example & co', 'title' => 'Lead', 'email' => 'person@example.test', 'phone' => '+228 90 00 00 00', 'website' => 'https://example.test/about?q=one&x=two']);
    expect($fields)->not->toBeNull();
    $html = SignatureRenderer::render($fields);
    expect($html)->toContain('Élodie &lt;Admin&gt;', 'Example &amp; co', 'mailto:person@example.test', 'tel:+22890000000', 'https://example.test/about?q=one&amp;x=two', '<table')
        ->not->toContain('<Admin>', '<script', '<img', '<iframe', '<style', 'javascript:');
});

it('rejects unexpected or unbounded fields, unsafe URLs, headers and contact strings', function () {
    $valid = ['name' => 'Synthetic Person', 'email' => 'person@example.test'];
    foreach ([
        ['name' => str_repeat('a', 81)], ['email' => "a@example.test\r\nBcc: x@example.test"],
        ['website' => 'javascript:alert(1)'], ['website' => 'http://example.test'], ['website' => 'https://example.test@evil.test'],
        ['website' => 'https://example.test\\evil'], ['phone' => '+228 abc'], ['logo' => 'arbitrary'], ['css' => 'arbitrary'],
        ['name' => "line\nfeed"], ['organization' => []], ['title' => "bad\xFF"],
    ] as $change) {
        expect(SignatureFields::parse([...$valid, ...$change]))->toBeNull();
    }
});

it('percent encodes email URI delimiters even when the display address contains an allowed question mark', function () {
    $fields = SignatureFields::parse(['name' => 'Synthetic Person', 'email' => 'person?subject@example.test']);
    expect($fields)->not->toBeNull();
    expect(SignatureRenderer::render($fields))->toContain('mailto:person%3Fsubject@example.test')->not->toContain('href="mailto:person?subject@');
});

it('never accidentally serializes private signature input values', function () {
    $fields = SignatureFields::parse(['name' => 'Synthetic Person', 'email' => 'person@example.test']);
    expect(json_encode($fields, JSON_THROW_ON_ERROR))->toBe('[]');
    expect(fn () => serialize($fields))->toThrow(LogicException::class);
});

it('pins this reviewed renderer version to its actual synthetic reference output', function () {
    $fields = SignatureFields::parse(['name' => 'Camille Mensah', 'organization' => 'Example Studio', 'title' => 'Operations Lead', 'email' => 'camille@example.test', 'phone' => '+228 00 00 00 00', 'website' => 'https://example.test']);
    expect(hash('sha256', SignatureRenderer::render($fields)))->toBe(SignatureRenderer::TEMPLATE_FINGERPRINT);
});
