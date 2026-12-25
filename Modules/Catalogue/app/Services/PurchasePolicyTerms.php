<?php

namespace Modules\Catalogue\Services;

use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Catalogue\PurchaseMode;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Catalogue\Models\Offer;
use NumberFormatter;
use ResourceBundle;

/** Normalize only explicitly supplied values. The web starting price never supplies checkout price. */
final class PurchasePolicyTerms
{
    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public static function draft(array $input): array
    {
        $rules = [
            'mode' => ['required', Rule::enum(PurchaseMode::class)],
            'fulfilment' => ['required', Rule::enum(FulfilmentKind::class)],
            'seller_id' => ['nullable', 'integer', 'min:1'],
            'currency' => ['nullable', 'string', 'regex:/^[A-Z]{3}$/D'],
            'minor_units' => ['nullable', 'integer', 'between:0,4'],
            'net' => ['nullable', 'string', 'regex:/^\d{1,16}(?:\.\d{1,4})?$/D'],
            'tax_rate' => ['nullable', 'string', 'regex:/^\d{1,3}(?:\.\d{1,4})?$/D'],
            'tax_policy' => ['nullable', 'string', 'max:160'],
            'terms_version' => ['nullable', 'string', 'max:100'],
            'terms_en' => ['nullable', 'string', 'max:6000'],
            'terms_fr' => ['nullable', 'string', 'max:6000'],
            'scope_en' => ['nullable', 'string', 'max:3000'],
            'scope_fr' => ['nullable', 'string', 'max:3000'],
            'effective_from' => ['nullable', 'date_format:Y-m-d'],
            'effective_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
            'asset_id' => ['prohibited'],
            'asset_version_id' => ['prohibited'],
            'release_id' => ['nullable', 'integer', 'min:1'],
            'capability_version' => ['nullable', 'string', 'max:100'],
            'feature_key' => ['nullable', 'string', 'max:80'],
            'duration_days' => ['nullable', 'integer', 'between:1,3660'],
            'output_format' => ['nullable', 'string', 'max:80'],
            'access_window' => ['nullable', Rule::in(['finite', 'non_expiring'])],
            'access_days' => ['nullable', 'integer', 'between:1,3660'],
        ];

        return Validator::make($input, $rules)->validate();
    }

    /** @param array<string,mixed> $draft
     * @return array<string,mixed>
     */
    public static function approve(array $draft): array
    {
        if ($draft['mode'] === PurchaseMode::Enquiry->value) {
            return ['mode' => PurchaseMode::Enquiry->value, 'fulfilment' => FulfilmentKind::Service->value];
        }

        $terms = Validator::make($draft, [
            'mode' => ['required', Rule::in([PurchaseMode::FixedRequest->value, PurchaseMode::Digital->value])],
            'fulfilment' => ['required', Rule::in($draft['mode'] === PurchaseMode::Digital->value
                ? [FulfilmentKind::Software->value, FulfilmentKind::Template->value, FulfilmentKind::Premium->value, FulfilmentKind::Generation->value]
                : [FulfilmentKind::Service->value])],
            'seller_id' => ['required', 'integer', 'min:1'],
            'currency' => ['required', 'string', 'regex:/^[A-Z]{3}$/D'],
            'minor_units' => ['required', 'integer', 'between:0,4'],
            'net' => ['required', 'string', 'regex:/^\d{1,16}(?:\.\d{1,4})?$/D'],
            'tax_rate' => ['required', 'string', 'regex:/^\d{1,3}(?:\.\d{1,4})?$/D'],
            'tax_policy' => ['required', 'string', 'max:160'],
            'terms_version' => ['required', 'string', 'max:100'],
            'terms_en' => ['required', 'string', 'max:6000'],
            'terms_fr' => ['required', 'string', 'max:6000'],
            'scope_en' => ['required', 'string', 'max:3000'],
            'scope_fr' => ['required', 'string', 'max:3000'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'effective_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
        ])->validate();

        $scale = (int) $terms['minor_units'];
        $net = (string) $terms['net'];
        $rate = (string) $terms['tax_rate'];
        if (! is_numeric($net) || ! is_numeric($rate) || bccomp($net, bcadd($net, '0', $scale), 4) !== 0 || bccomp($rate, '100', 4) > 0
            || self::currencyScale((string) $terms['currency']) !== $scale) {
            throw ValidationException::withMessages(['net' => __('Check the amount, tax rate and currency precision.')]);
        }
        // Explicit scale; half-up rounding of non-negative tax. No floats or hidden tax defaults.
        $half = match ($scale) {
            0 => '0.5',
            1 => '0.05',
            2 => '0.005',
            3 => '0.0005',
            default => '0.00005',
        };
        $tax = bcadd(bcdiv(bcmul($net, $rate, 8), '100', 10), $half, $scale);
        $total = bcadd($net, $tax, $scale);
        if (bccomp($total, '9999999999999999.9999', 4) > 0) {
            throw ValidationException::withMessages(['net' => __('Check the amount, tax rate and currency precision.')]);
        }
        if ($draft['mode'] === PurchaseMode::Digital->value && bccomp($total, '0', 4) <= 0) {
            throw ValidationException::withMessages(['net' => __('Digital purchases require a positive approved total.')]);
        }
        $terms['net'] = bcadd($net, '0', 4);
        $terms['tax_rate'] = bcadd($rate, '0', 4);
        $terms['tax'] = bcadd($tax, '0', 4);
        $terms['total'] = bcadd($total, '0', 4);

        return $terms;
    }

    /** ISO currency precision comes from the installed ICU data, not a manager-entered number. */
    public static function currencyScale(string $currency): ?int
    {
        if (! class_exists(NumberFormatter::class) || ! class_exists(ResourceBundle::class)) {
            return null;
        }
        $bundle = ResourceBundle::create('en', 'ICUDATA-curr');
        $currencies = $bundle?->get('Currencies');
        if (! $currencies instanceof ResourceBundle || $currencies->get($currency) === null) {
            return null;
        }
        $formatter = new NumberFormatter('en', NumberFormatter::CURRENCY);
        if (! $formatter->setTextAttribute(NumberFormatter::CURRENCY_CODE, $currency)) {
            return null;
        }
        $digits = $formatter->getAttribute(NumberFormatter::FRACTION_DIGITS);

        return $digits >= 0 && $digits <= 4 ? $digits : null;
    }

    /** Canonical content digest; republishing even identical copy requires a new approval. */
    public static function publicationHash(Offer $offer): ?string
    {
        if (! $offer->active || $offer->published_content === null || $offer->published_at === null) {
            return null;
        }

        return hash('sha256', serialize([$offer->purchase_publication_token, $offer->published_at->toIso8601String(), $offer->published_content]));
    }
}
