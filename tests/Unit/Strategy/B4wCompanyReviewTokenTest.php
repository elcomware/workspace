<?php

use Modules\Strategy\Services\B4wCompanyReviewToken;

it('canonicalises map ordering but preserves exact evidence and ordered lists', function (): void {
    $a = ['as_of' => '2026-12-31', 'basis' => ['2' => ['observations' => [['id' => 1, 'value' => '10.00001'], ['id' => 2, 'value' => '20.00000']]]], 'score' => '10.00'];
    $b = ['score' => '10.00', 'basis' => ['2' => ['observations' => [['value' => '10.00001', 'id' => 1], ['value' => '20.00000', 'id' => 2]]]], 'as_of' => '2026-12-31'];
    expect(B4wCompanyReviewToken::digest($a))->toBe(B4wCompanyReviewToken::digest($b));
    $b['basis']['2']['observations'][0]['value'] = '10.00002';
    expect(B4wCompanyReviewToken::digest($a))->not->toBe(B4wCompanyReviewToken::digest($b));
    $b = $a;
    $b['basis']['2']['observations'] = array_reverse($b['basis']['2']['observations']);
    expect(B4wCompanyReviewToken::digest($a))->not->toBe(B4wCompanyReviewToken::digest($b));
    $b = $a;
    $b['as_of'] = '2027-01-01';
    expect(B4wCompanyReviewToken::digest($a))->not->toBe(B4wCompanyReviewToken::digest($b));
});
