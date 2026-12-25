<?php

use App\Contracts\Portal\ClientDocumentCursor;
use App\Contracts\Portal\ClientDocumentEntry;
use App\Contracts\Portal\ClientDocumentKind;
use App\Contracts\Portal\ClientDocumentScan;
use App\Contracts\Portal\ClientDocumentSource;
use App\Contracts\Portal\ScannedClientDocumentSource;
use App\Models\User;
use Modules\Portal\Services\ClientDocumentRegister;

it('does not skip unseen eligible documents behind a bounded source scan', function (): void {
    $viewer = User::factory()->make(['email_verified_at' => now()]);
    $row = static fn (ClientDocumentKind $kind, int $id, string $date): ClientDocumentEntry => new ClientDocumentEntry($kind, $id, $date, 'Document', null, 'available', null, '/portal/documents');
    $complete = new class($row(ClientDocumentKind::Certificate, 1, '2026-12-20'), $row(ClientDocumentKind::Certificate, 2, '2026-12-10')) implements ClientDocumentSource
    {
        public function __construct(private ClientDocumentEntry $new, private ClientDocumentEntry $old) {}

        public function entries(User $viewer, ?ClientDocumentKind $kind, string $search, ?ClientDocumentCursor $after, int $limit, array $projects = []): array
        {
            return array_values(array_filter([$this->new, $this->old], fn (ClientDocumentEntry $row) => $after === null || $row->order() < $after->order()));
        }
    };
    $scanned = new class($row(ClientDocumentKind::Generated, 3, '2026-12-15')) implements ScannedClientDocumentSource
    {
        public function __construct(private ClientDocumentEntry $next) {}

        public function entries(User $viewer, ?ClientDocumentKind $kind, string $search, ?ClientDocumentCursor $after, int $limit, array $projects = []): array
        {
            return $this->scan($viewer, $kind, $search, $after, $limit, $projects)->entries;
        }

        public function scan(User $viewer, ?ClientDocumentKind $kind, string $search, ?ClientDocumentCursor $after, int $limit, array $projects = []): ClientDocumentScan
        {
            return $after === null ? new ClientDocumentScan([], new ClientDocumentCursor('2026-12-18', ClientDocumentKind::Generated, 1)) : new ClientDocumentScan([$this->next]);
        }
    };
    $register = new ClientDocumentRegister([$complete, $scanned]);
    $first = $register->read($viewer, null, '', null, []);
    expect(array_map(fn ($entry) => $entry->id, $first['rows']))->toBe([1]);
    expect($first['next']?->date)->toBe('2026-12-18');
    $second = $register->read($viewer, null, '', $first['next'], []);
    expect(array_map(fn ($entry) => $entry->id, $second['rows']))->toBe([3, 2])->and($second['next'])->toBeNull();
});
