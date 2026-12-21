<?php

namespace Modules\Access\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Validation\ValidationException;
use Modules\Access\Models\LegalEntity;
use Modules\Access\Services\AuditLogger;

final class UpdateLegalEntity
{
    public function __construct(
        private readonly LegalEntityRules $rules,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array{name?: string, legal_form?: string, country?: string, currency?: string|null, fiscal_year_start_month?: int|null, tax_id?: string|null, registration_number?: string|null, address?: string|null} $data */
    public function handle(Organization $organization, Membership $actor, LegalEntity $entity, array $data): LegalEntity
    {
        if ($entity->organization_id !== $organization->id) {
            abort(404);
        }

        $name = array_key_exists('name', $data) ? trim($data['name']) : $entity->name;
        if ($name === '' || mb_strlen($name) > 160) {
            throw ValidationException::withMessages(['name' => 'Enter a legal name of up to 160 characters.']);
        }

        $countryChanged = array_key_exists('country', $data) && strtoupper(trim($data['country'])) !== $entity->country;
        $country = array_key_exists('country', $data) ? strtoupper(trim($data['country'])) : $entity->country;
        $pack = $this->rules->packFor($country);

        $currency = array_key_exists('currency', $data)
            ? $this->rules->currency($data['currency'], $pack->currency, $entity->currency)
            : ($countryChanged
                ? $this->rules->currency(null, $pack->currency, $entity->currency)
                : $entity->currency);

        $legalForm = array_key_exists('legal_form', $data)
            ? $this->rules->legalForm($data['legal_form'])
            : $entity->legal_form;

        $fiscalYearStartMonth = array_key_exists('fiscal_year_start_month', $data)
            ? $this->rules->fiscalYearStartMonth($data['fiscal_year_start_month'])
            : $entity->fiscal_year_start_month;

        $entity->fill([
            'name' => $name,
            'legal_form' => $legalForm,
            'country' => $pack->code,
            'currency' => $currency,
            'pack_code' => $pack->code,
            'fiscal_year_start_month' => $fiscalYearStartMonth,
            'tax_id' => array_key_exists('tax_id', $data) ? $this->rules->nullableText($data['tax_id'], 40) : $entity->tax_id,
            'registration_number' => array_key_exists('registration_number', $data) ? $this->rules->nullableText($data['registration_number'], 60) : $entity->registration_number,
            'address' => array_key_exists('address', $data) ? $this->rules->nullableText($data['address'], 300) : $entity->address,
        ])->save();

        $this->audit->record($organization, $actor, 'legal_entity.updated', 'legal_entity', $entity->id, [
            'name' => $entity->name,
            'legal_form' => $entity->legal_form,
            'country' => $entity->country,
            'pack_code' => $entity->pack_code,
        ]);

        return $entity;
    }
}
