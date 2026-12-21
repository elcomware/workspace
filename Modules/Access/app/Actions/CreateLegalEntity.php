<?php

namespace Modules\Access\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Validation\ValidationException;
use Modules\Access\Models\LegalEntity;
use Modules\Access\Services\AuditLogger;

final class CreateLegalEntity
{
    public function __construct(
        private readonly LegalEntityRules $rules,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array{name: string, legal_form: string, country: string, currency?: string|null, fiscal_year_start_month?: int|null, tax_id?: string|null, registration_number?: string|null, address?: string|null} $data */
    public function handle(Organization $organization, Membership $actor, array $data): LegalEntity
    {
        $name = trim($data['name']);
        if ($name === '' || mb_strlen($name) > 160) {
            throw ValidationException::withMessages(['name' => 'Enter a legal name of up to 160 characters.']);
        }

        $pack = $this->rules->packFor($data['country']);

        $entity = LegalEntity::create([
            'organization_id' => $organization->id,
            'name' => $name,
            'code' => LegalEntity::nextCode($organization->id, $pack->code),
            'legal_form' => $this->rules->legalForm($data['legal_form']),
            'country' => $pack->code,
            'currency' => $this->rules->currency($data['currency'] ?? null, $pack->currency),
            'pack_code' => $pack->code,
            'fiscal_year_start_month' => $this->rules->fiscalYearStartMonth($data['fiscal_year_start_month'] ?? 1),
            'tax_id' => $this->rules->nullableText($data['tax_id'] ?? null, 40),
            'registration_number' => $this->rules->nullableText($data['registration_number'] ?? null, 60),
            'address' => $this->rules->nullableText($data['address'] ?? null, 300),
            'is_primary' => false,
            'status' => 'active',
        ]);

        $this->audit->record($organization, $actor, 'legal_entity.created', 'legal_entity', $entity->id, [
            'name' => $entity->name,
            'legal_form' => $entity->legal_form,
            'country' => $entity->country,
            'pack_code' => $entity->pack_code,
        ]);

        return $entity;
    }
}
