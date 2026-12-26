<?php

namespace Modules\Sales\Services;

use Modules\Sales\Models\Account;
use Modules\Sales\Models\Contact;
use Modules\Sales\Models\Enquiry;
use Modules\Sales\Models\Opportunity;

final class ContactWorkbenchData
{
    private const int LIMIT = 20;

    /** @return array<string, mixed> */
    public function accounts(int $orgId, string $search, int $page): array
    {
        $query = Account::query()->where('organization_id', $orgId);
        if ($search !== '') {
            $like = '%'.strtr(mb_strtolower($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(fn ($searchQuery) => $searchQuery->whereRaw("lower(name) like ? escape '!'", [$like])->orWhereRaw("lower(coalesce(short_code, '')) like ? escape '!'", [$like]));
        }
        $result = $query->orderBy('name')->orderBy('id')->simplePaginate(self::LIMIT, ['id', 'name', 'kind', 'status', 'short_code'], 'page', $page);

        return [
            'accounts' => $result->getCollection()->map(static fn (Account $account): array => [
                'id' => $account->id,
                'name' => $account->name,
                'kind' => $account->kind,
                'status' => $account->status,
                'short_code' => $account->short_code,
            ])->values()->all(),
            'page' => $result->currentPage(),
            'more' => $result->hasMorePages(),
        ];
    }

    /** @return array<string, mixed> */
    public function profile(int $orgId, string $record, bool $canViewAccounts = true, bool $canViewEnquiries = true): array
    {
        $id = (int) substr($record, 1);
        $contactId = null;
        $accountId = null;
        $lead = null;

        switch ($record[0]) {
            case 'a':
                $accountId = $id;
                break;
            case 'c':
                $contactId = $id;
                break;
            case 'e':
                $enquiry = Enquiry::query()->where('organization_id', $orgId)->whereIn('status', ['new', 'lost'])->whereDoesntHave('opportunity')->findOrFail($id);
                $contactId = $enquiry->contact_id;
                $lead = self::enquiryRow($enquiry);
                break;
            case 'o':
                $opportunity = Opportunity::query()->where('organization_id', $orgId)->with('stage')->findOrFail($id);
                $contactId = $opportunity->contact_id;
                $accountId = $opportunity->account_id;
                $lead = self::opportunityRow($opportunity);
                break;
        }

        $contact = $contactId === null ? null : Contact::query()->where('organization_id', $orgId)
            ->when($accountId !== null, fn ($query) => $query->where('account_id', $accountId))->findOrFail($contactId);
        $accountId ??= $contact?->account_id;
        $account = $accountId === null || ! $canViewAccounts ? null : Account::query()->where('organization_id', $orgId)->with(['owner' => fn ($query) => $query->where('organization_id', $orgId)->with('user')])->findOrFail($accountId);
        $people = [];
        $peopleCount = 0;
        $enquiries = ['rows' => [], 'count' => 0];
        $contactEnquiries = $enquiries;
        if ($account instanceof Account) {
            $members = Contact::query()->where('organization_id', $orgId)->where('account_id', $account->id);
            $peopleCount = (clone $members)->count();
            $people = $members->orderBy('name')->orderBy('id')->limit(self::LIMIT)->get()
                ->map(self::contactRow(...))->all();
            if ($canViewEnquiries) {
                $enquiries = $this->enquiries($orgId, $account->id, null);
            }
        }
        if ($canViewEnquiries && $contact instanceof Contact) {
            $contactEnquiries = $this->enquiries($orgId, $accountId, $contact->id);
        }

        return [
            'canViewEnquiries' => $canViewEnquiries,
            'contact' => $contact === null ? null : self::contactRow($contact),
            'account' => $account === null ? null : [
                'id' => $account->id,
                'name' => $account->name,
                'kind' => $account->kind,
                'status' => $account->status,
                'website' => $account->website,
                'country' => $account->country,
                'owner_name' => $account->owner?->user->name,
                'client_number' => $account->client_number,
                'short_code' => $account->short_code,
            ],
            'lead' => $lead,
            'people' => $people,
            'people_count' => $peopleCount,
            'enquiries' => $enquiries['rows'],
            'enquiry_count' => $enquiries['count'],
            'contact_enquiries' => $contactEnquiries['rows'],
            'contact_enquiry_count' => $contactEnquiries['count'],
        ];
    }

    /** @return array<string, mixed> */
    private static function contactRow(Contact $contact): array
    {
        return [
            'id' => $contact->id,
            'account_id' => $contact->account_id,
            'name' => $contact->name,
            'email' => $contact->email,
            'phone' => $contact->phone,
            'job_title' => $contact->job_title,
            'consent_at' => $contact->consent_at?->toIso8601String(),
        ];
    }

    /** @return array{id: string, title: string, summary: string, stage: string, date: string} */
    private static function opportunityRow(Opportunity $opportunity): array
    {
        return [
            'id' => 'o'.$opportunity->id,
            'title' => $opportunity->title,
            'summary' => mb_substr($opportunity->needs, 0, 240),
            'stage' => SalesDashboardData::lane($opportunity->stage->name),
            'date' => $opportunity->created_at->toIso8601String(),
        ];
    }

    /** @return array{id: string, title: string, summary: string, stage: string, date: string} */
    private static function enquiryRow(Enquiry $enquiry): array
    {
        return [
            'id' => 'e'.$enquiry->id,
            'title' => $enquiry->sender,
            'summary' => mb_substr($enquiry->needs, 0, 240),
            'stage' => $enquiry->status === 'lost' ? 'Lost' : 'New',
            'date' => $enquiry->received_at->toIso8601String(),
        ];
    }

    /** @return array{rows: list<array{id: string, title: string, summary: string, stage: string, date: string}>, count: int} */
    private function enquiries(int $orgId, int $accountId, ?int $contactId): array
    {
        $opportunities = Opportunity::query()->where('organization_id', $orgId)->where('account_id', $accountId)
            ->when($contactId !== null, fn ($query) => $query->where('contact_id', $contactId));
        $enquiries = Enquiry::query()->where('organization_id', $orgId)->whereIn('status', ['new', 'lost'])
            ->whereDoesntHave('opportunity')->whereHas('contact', fn ($query) => $query->where('organization_id', $orgId)->where('account_id', $accountId))
            ->when($contactId !== null, fn ($query) => $query->where('contact_id', $contactId));
        $count = (clone $opportunities)->count() + (clone $enquiries)->count();
        $rows = [
            ...$opportunities->with('stage')->latest('created_at')->orderByDesc('id')->limit(self::LIMIT)->get()->map(self::opportunityRow(...))->all(),
            ...$enquiries->latest('received_at')->orderByDesc('id')->limit(self::LIMIT)->get()->map(self::enquiryRow(...))->all(),
        ];
        usort($rows, static fn (array $a, array $b): int => strcmp($b['date'], $a['date']) ?: strcmp($b['id'], $a['id']));

        return ['rows' => array_slice($rows, 0, self::LIMIT), 'count' => $count];
    }
}
