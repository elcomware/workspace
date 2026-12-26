<?php

namespace Modules\Documents\Services;

use App\Contracts\Delivery\ProjectPortfolio;
use App\Contracts\People\StaffDirectory;
use App\Contracts\Sales\ClientCorrespondence;
use App\Contracts\Sales\CorrespondentClient;
use Illuminate\Support\Carbon;

/**
 * Records the studio can insert into a draft ("Insert details from"): clients
 * and proposals (Sales), projects (Delivery) and colleagues (People). Each
 * area is read through its core contract only, so a disabled module simply
 * contributes an empty group.
 */
final class MergeRecords
{
    public function __construct(
        private readonly ClientCorrespondence $sales,
        private readonly ProjectPortfolio $delivery,
        private readonly StaffDirectory $people,
    ) {}

    /** @return list<array{name: string, rows: list<array{key: string, label: string, email: string, fields: array<string, string>}>}> */
    public function groups(int $organizationId, bool $canClients, bool $canProposals, bool $canProjects, bool $canEmployees): array
    {
        $clients = [];
        $byAccount = [];
        foreach ($canClients ? $this->sales->clients($organizationId) : [] as $client) {
            $row = $this->client($client);
            $clients[] = $row;
            $byAccount[$client->accountId] = $row;
        }

        $proposals = [];
        foreach ($canProposals ? $this->sales->proposals($organizationId) : [] as $proposal) {
            $client = $byAccount[$proposal->accountId] ?? null;
            $items = [];
            foreach ($proposal->items as $item) {
                $items[] = '- '.$item->label.' × '.self::number($item->quantity).'  ·  '.self::money($item->quantity * $item->unitPrice, $proposal->currency);
            }
            $items[] = 'Total  ·  '.self::money($proposal->total(), $proposal->currency);
            $proposals[] = [
                'key' => 'quote:'.$proposal->id,
                'label' => $proposal->title.' · '.($client['label'] ?? $proposal->status),
                'email' => $client['email'] ?? '',
                'fields' => [
                    ...($client['fields'] ?? []),
                    'terms' => implode("\n", array_filter([
                        $proposal->terms,
                        $proposal->validUntil !== null ? 'Valid until '.self::date($proposal->validUntil).'.' : '',
                    ])),
                    'items' => implode("\n", $items),
                ],
            ];
        }

        $projects = [];
        foreach ($canProjects ? $this->delivery->projects($organizationId) : [] as $project) {
            $client = $byAccount[$project->accountId] ?? null;
            $projects[] = [
                'key' => 'project:'.$project->id,
                'label' => $project->name,
                'email' => $client['email'] ?? '',
                'fields' => [
                    ...($client['fields'] ?? []),
                    'organisation' => $project->client,
                    'project' => $project->name,
                    'recipient' => $client['fields']['recipient'] ?? $project->client,
                    'progress' => implode('  ·  ', array_filter([
                        ucfirst(str_replace('_', ' ', $project->status)),
                        $project->tasksDone.' of '.$project->tasksTotal.' tasks complete',
                        $project->due !== null ? 'Due '.self::date($project->due) : '',
                    ])),
                ],
            ];
        }

        $staff = [];
        foreach ($canEmployees ? $this->people->forOrganization($organizationId) : [] as $member) {
            $staff[] = [
                'key' => 'employee:'.$member->employeeId,
                'label' => $member->name,
                'email' => '',
                'fields' => array_filter([
                    'recipient' => $member->name,
                    'organisation' => $member->unit ?? '',
                ]),
            ];
        }

        return [
            ...($canClients ? [['name' => 'Client records', 'rows' => $clients]] : []),
            ...($canProposals ? [['name' => 'Proposals', 'rows' => $proposals]] : []),
            ...($canProjects ? [['name' => 'Projects', 'rows' => $projects]] : []),
            ...($canEmployees ? [['name' => 'Employees', 'rows' => $staff]] : []),
        ];
    }

    /** @return array{key: string, label: string, email: string, fields: array<string, string>} */
    private function client(CorrespondentClient $client): array
    {
        return [
            'key' => 'lead:'.$client->accountId,
            'label' => $client->organisation,
            'email' => $client->email ?? '',
            'fields' => [
                'recipient' => $client->contact,
                'organisation' => $client->organisation,
                'objective' => $client->objective,
                'next' => $client->next,
                'items' => implode("\n", array_map(static fn (string $t): string => '- '.$t, $client->requested)),
            ],
        ];
    }

    private static function money(float $amount, string $currency): string
    {
        $label = $currency === 'XOF' ? 'FCFA' : $currency;

        return number_format($amount, 0, ',', "\u{202F}").' '.$label;
    }

    private static function number(float $n): string
    {
        return floor($n) === $n ? (string) (int) $n : (string) $n;
    }

    private static function date(string $date): string
    {
        return Carbon::parse($date)->format('j F Y');
    }
}
