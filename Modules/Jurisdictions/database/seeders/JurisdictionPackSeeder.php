<?php

namespace Modules\Jurisdictions\Database\Seeders;

use App\Support\Seeding\DemoData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Jurisdictions\Models\JurisdictionFilingObligation;
use Modules\Jurisdictions\Models\JurisdictionPack;
use Modules\Jurisdictions\Models\JurisdictionPackAccount;
use Modules\Jurisdictions\Models\JurisdictionTaxRate;
use Modules\Jurisdictions\Services\JurisdictionCache;
use RuntimeException;

class JurisdictionPackSeeder extends Seeder
{
    private const string SYSCOHADA_SOURCE = 'Acte uniforme OHADA relatif au droit comptable et à l\'information financière (2017) — to be verified';

    /** @var list<array{code: string, kind: string, parent_code: string|null, name: string, country: string|null, currency: string|null, framework: string, status: string}> */
    private const array PACKS = [
        ['code' => 'SYSCOHADA-2017', 'kind' => 'framework', 'parent_code' => null, 'name' => 'SYSCOHADA (revised 2017)', 'country' => null, 'currency' => null, 'framework' => 'SYSCOHADA-2017', 'status' => 'draft'],
        ['code' => 'UEMOA', 'kind' => 'zone', 'parent_code' => 'SYSCOHADA-2017', 'name' => 'UEMOA (West African Economic and Monetary Union)', 'country' => null, 'currency' => 'XOF', 'framework' => 'SYSCOHADA-2017', 'status' => 'draft'],
        ['code' => 'TG', 'kind' => 'country', 'parent_code' => 'UEMOA', 'name' => 'Togo', 'country' => 'TG', 'currency' => 'XOF', 'framework' => 'SYSCOHADA-2017', 'status' => 'draft'],
        ['code' => 'BJ', 'kind' => 'country', 'parent_code' => 'UEMOA', 'name' => 'Benin', 'country' => 'BJ', 'currency' => 'XOF', 'framework' => 'SYSCOHADA-2017', 'status' => 'needs_setup'],
        ['code' => 'CI', 'kind' => 'country', 'parent_code' => 'UEMOA', 'name' => 'Côte d\'Ivoire', 'country' => 'CI', 'currency' => 'XOF', 'framework' => 'SYSCOHADA-2017', 'status' => 'needs_setup'],
        ['code' => 'SN', 'kind' => 'country', 'parent_code' => 'UEMOA', 'name' => 'Senegal', 'country' => 'SN', 'currency' => 'XOF', 'framework' => 'SYSCOHADA-2017', 'status' => 'needs_setup'],
        ['code' => 'GW', 'kind' => 'country', 'parent_code' => 'UEMOA', 'name' => 'Guinea-Bissau', 'country' => 'GW', 'currency' => 'XOF', 'framework' => 'SYSCOHADA-2017', 'status' => 'needs_setup'],
        ['code' => 'BF', 'kind' => 'country', 'parent_code' => 'UEMOA', 'name' => 'Burkina Faso', 'country' => 'BF', 'currency' => 'XOF', 'framework' => 'SYSCOHADA-2017', 'status' => 'needs_setup'],
        ['code' => 'ML', 'kind' => 'country', 'parent_code' => 'UEMOA', 'name' => 'Mali', 'country' => 'ML', 'currency' => 'XOF', 'framework' => 'SYSCOHADA-2017', 'status' => 'needs_setup'],
        ['code' => 'NE', 'kind' => 'country', 'parent_code' => 'UEMOA', 'name' => 'Niger', 'country' => 'NE', 'currency' => 'XOF', 'framework' => 'SYSCOHADA-2017', 'status' => 'needs_setup'],
        ['code' => 'GN', 'kind' => 'country', 'parent_code' => 'SYSCOHADA-2017', 'name' => 'Guinea', 'country' => 'GN', 'currency' => 'GNF', 'framework' => 'SYSCOHADA-2017', 'status' => 'needs_setup'],
        ['code' => 'IFRS', 'kind' => 'framework', 'parent_code' => null, 'name' => 'IFRS', 'country' => null, 'currency' => null, 'framework' => 'IFRS', 'status' => 'needs_setup'],
        ['code' => 'GH', 'kind' => 'country', 'parent_code' => 'IFRS', 'name' => 'Ghana', 'country' => 'GH', 'currency' => 'GHS', 'framework' => 'IFRS', 'status' => 'needs_setup'],
        ['code' => 'NG', 'kind' => 'country', 'parent_code' => 'IFRS', 'name' => 'Nigeria', 'country' => 'NG', 'currency' => 'NGN', 'framework' => 'IFRS', 'status' => 'needs_setup'],
        ['code' => 'LR', 'kind' => 'country', 'parent_code' => 'IFRS', 'name' => 'Liberia', 'country' => 'LR', 'currency' => 'LRD', 'framework' => 'IFRS', 'status' => 'needs_setup'],
        ['code' => 'SL', 'kind' => 'country', 'parent_code' => 'IFRS', 'name' => 'Sierra Leone', 'country' => 'SL', 'currency' => 'SLE', 'framework' => 'IFRS', 'status' => 'needs_setup'],
        ['code' => 'GM', 'kind' => 'country', 'parent_code' => 'IFRS', 'name' => 'The Gambia', 'country' => 'GM', 'currency' => 'GMD', 'framework' => 'IFRS', 'status' => 'needs_setup'],
        ['code' => 'SNC-CV', 'kind' => 'framework', 'parent_code' => null, 'name' => 'SNC (Cabo Verde)', 'country' => null, 'currency' => null, 'framework' => 'SNC-CV', 'status' => 'needs_setup'],
        ['code' => 'CV', 'kind' => 'country', 'parent_code' => 'SNC-CV', 'name' => 'Cabo Verde', 'country' => 'CV', 'currency' => 'CVE', 'framework' => 'SNC-CV', 'status' => 'needs_setup'],
    ];

    public function run(): void
    {
        $includeExamples = DemoData::allowed();
        DB::transaction(function () use ($includeExamples): void {
            $this->seedPacks($includeExamples);
            $this->seedAccounts($includeExamples);
            if ($includeExamples) {
                $this->seedExampleTogoRules();
            }
        });

        DB::afterCommit(static fn () => JurisdictionCache::flush());
    }

    private function seedPacks(bool $updateExisting): void
    {
        foreach (self::PACKS as $pack) {
            $identity = ['code' => $pack['code']];
            $values = [
                'kind' => $pack['kind'],
                'parent_code' => $pack['parent_code'],
                'name' => $pack['name'],
                'country' => $pack['country'],
                'currency' => $pack['currency'],
                'framework' => $pack['framework'],
                'status' => $pack['status'],
                'source' => $pack['framework'] === 'SYSCOHADA-2017' ? self::SYSCOHADA_SOURCE : null,
            ];

            if ($updateExisting) {
                $existing = JurisdictionPack::query()->where($identity)->first();
                $values['status'] = $existing?->status === 'verified' ? 'verified' : $pack['status'];
                JurisdictionPack::query()->updateOrCreate($identity, $values);
            } else {
                // Explicit reference initialization may fill gaps, never overwrite reviewed metadata.
                JurisdictionPack::query()->firstOrCreate($identity, $values);
            }
        }
    }

    private function seedAccounts(bool $updateExisting): void
    {
        $path = __DIR__.'/data/syscohada-core-accounts.csv';
        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw new RuntimeException('Could not open the SYSCOHADA core accounts file.');
        }

        try {
            $header = fgetcsv($handle, 0, ',', '"', '');
            if ($header === false) {
                throw new RuntimeException('The SYSCOHADA core accounts file is empty.');
            }

            $accounts = 0;
            while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                if ($row === [null] || $row[0] === null || trim($row[0]) === '') {
                    continue;
                }

                if (count($row) !== 10) {
                    throw new RuntimeException('Each SYSCOHADA core accounts row must have 10 values; got '.count($row).'.');
                }

                $accounts++;
                $code = trim($row[0]);

                $identity = [
                    'pack_code' => 'SYSCOHADA-2017',
                    'code' => $code,
                    'effective_from' => null,
                ];
                $values = [
                    'name_fr' => $row[1],
                    'name_en' => $row[2] === '' ? null : $row[2],
                    'class' => (int) $row[3],
                    'category' => $row[4],
                    'normal_side' => $row[5],
                    'parent_code' => $row[6] === '' ? null : $row[6],
                    'postable' => filter_var($row[7], FILTER_VALIDATE_BOOLEAN),
                    'role' => $row[8] === '' ? null : $row[8],
                    'section' => $row[9] === '' ? null : $row[9],
                ];
                if ($updateExisting) {
                    JurisdictionPackAccount::query()->updateOrCreate($identity, $values);
                } else {
                    JurisdictionPackAccount::query()->firstOrCreate($identity, $values);
                }
            }

            if ($accounts !== 121) {
                throw new RuntimeException('Expected 121 SYSCOHADA core accounts, loaded '.$accounts.'.');
            }
        } finally {
            fclose($handle);
        }
    }

    private function seedExampleTogoRules(): void
    {
        JurisdictionTaxRate::query()->updateOrCreate(
            [
                'pack_code' => 'TG',
                'code' => 'VAT_STANDARD',
                'effective_from' => null,
            ],
            [
                'name' => 'TVA (taux normal)',
                'kind' => 'vat',
                'rate' => '18.0000',
                'effective_to' => null,
                'source' => 'To be verified by an accountant',
            ],
        );

        JurisdictionFilingObligation::query()->updateOrCreate(
            [
                'pack_code' => 'TG',
                'code' => 'VAT_RETURN',
            ],
            [
                'name' => 'Déclaration de TVA',
                'authority' => 'OTR',
                'frequency' => 'monthly',
                'due_rule' => null,
                'source' => null,
            ],
        );
    }
}
