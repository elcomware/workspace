<?php

namespace Modules\Payroll\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Payroll\Models\PayComponent;

final class CreatePayComponent
{
    public function __construct(private readonly AuditTrail $audit) {}

    /** @param array{code: string, label: string, category: string, payer: string, taxable: bool} $data */
    public function handle(Organization $organization, Membership $actor, array $data): PayComponent
    {
        $category = in_array($data['category'], ['earning', 'deduction', 'employer_contribution'], true) ? $data['category'] : 'earning';
        $payer = $category === 'employer_contribution' ? 'employer' : (in_array($data['payer'], ['employer', 'employee'], true) ? $data['payer'] : 'employee');

        return DB::transaction(function () use ($organization, $actor, $data, $category, $payer): PayComponent {
            $component = PayComponent::create([
                'organization_id' => $organization->id,
                'code' => Str::upper(trim($data['code'])),
                'label' => trim($data['label']),
                'category' => $category,
                'payer' => $payer,
                'taxable' => $data['taxable'],
            ]);

            $this->audit->record($organization, $actor, 'payroll.component.created', 'pay_component', $component->id, [
                'code' => $component->code,
                'category' => $category,
                'payer' => $payer,
            ]);

            return $component;
        });
    }
}
