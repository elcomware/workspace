<?php

use Illuminate\Support\Carbon;
use Modules\Learning\Models\LearningCredential;
use Modules\Learning\Services\CertificatePdf;
use Tests\TestCase;

uses(TestCase::class);

it('renders branded French certificate with real Latin diacritics and refuses unsupported scripts', function (): void {
    $snapshot = ['brand' => ['name' => 'Elcomware', 'tagline' => 'Pensé pour votre métier'], 'issuer' => 'Elcomware Studio', 'learner' => 'Élodie Dɔŋ', 'course' => 'Communication visuelle', 'locale' => 'fr', 'rule' => 'summative', 'evidence' => []];
    $credential = new LearningCredential(['reference' => '01AAAAAAAAAAAAAAAAAAAAAAAA', 'snapshot' => $snapshot, 'issued_at' => Carbon::parse('2026-12-25 12:00:00 UTC')]);
    $renderer = new CertificatePdf;
    $pdf = $renderer->render($credential);
    expect($pdf)->toStartWith('%PDF-1.4')->toContain('/MediaBox [0 0 842 595]')->toContain('%%EOF');

    $jpeg = $renderer->preview($pdf);
    expect($jpeg)->toBeString()->toStartWith("\xff\xd8");
    if ($jpeg === null || ($shape = getimagesizefromstring($jpeg)) === false) {
        throw new RuntimeException('Expected a valid issued image.');
    }
    expect($shape[0])->toBe(3508);
    expect($renderer->preview($pdf.'unexpected'))->toBeNull();
    expect($renderer->preview(str_replace('/DCTDecode', '/FlateDecode', $pdf)))->toBeNull();
    $snapshot['learner'] = 'ليلى';
    $credential->snapshot = $snapshot;
    expect(fn () => $renderer->render($credential))->toThrow(RuntimeException::class);
});
