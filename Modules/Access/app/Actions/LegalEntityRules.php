<?php

namespace Modules\Access\Actions;

use App\Contracts\Jurisdictions\JurisdictionPacks;
use App\Contracts\Jurisdictions\PackSummary;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Access\Models\LegalEntity;

final class LegalEntityRules
{
    public function __construct(private readonly JurisdictionPacks $packs) {}

    public function packFor(string $country): PackSummary
    {
        $code = Str::upper(trim($country));
        $pack = $this->packs->find($code);

        if (! $pack instanceof PackSummary || $pack->kind !== 'country') {
            throw ValidationException::withMessages(['country' => __('Choose a country that has a jurisdiction pack.')]);
        }

        return $pack;
    }

    public function legalForm(string $legalForm): string
    {
        $form = Str::upper(trim($legalForm));
        if (! in_array($form, LegalEntity::LEGAL_FORMS, true)) {
            throw ValidationException::withMessages(['legal_form' => __('Choose a valid legal form.')]);
        }

        return $form;
    }

    public function currency(?string $currency, ?string $packCurrency, ?string $fallback = null): string
    {
        $value = trim((string) $currency);
        if ($value === '') {
            $value = trim((string) ($packCurrency ?? $fallback ?? ''));
        }

        if (preg_match('/^[A-Za-z]{3}$/', $value) !== 1) {
            throw ValidationException::withMessages(['currency' => __('This country pack has no currency yet. Enter a three-letter currency code.')]);
        }

        return Str::upper($value);
    }

    public function fiscalYearStartMonth(mixed $month): int
    {
        $value = is_numeric($month) ? (int) $month : 1;
        if ($value < 1 || $value > 12) {
            throw ValidationException::withMessages(['fiscal_year_start_month' => __('The fiscal year must start between month 1 and month 12.')]);
        }

        return $value;
    }

    public function nullableText(mixed $value, int $max): ?string
    {
        if ($value === null) {
            return null;
        }

        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }

        if (mb_strlen($text) > $max) {
            throw ValidationException::withMessages(['value' => __('The value is too long.')]);
        }

        return $text;
    }
}
