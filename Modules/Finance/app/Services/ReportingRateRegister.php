<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Calendar\AccountingYears;
use App\Models\Membership;
use App\Models\Organization;
use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

/** A settings register only; does not supply rates to reports or financial operations. */
final class ReportingRateRegister
{
    private const string PURPOSE = 'reporting_close';

    public function __construct(
        private readonly LegalEntities $entities,
        private readonly ReportingRateAccess $access,
        private readonly AccountingYears $years,
        private readonly AuditTrail $audit,
    ) {}

    public function record(Organization $org, Membership $actor, int $entityId, string $quote, string $date, string $rate, string $source): int
    {
        return DB::transaction(function () use ($org, $actor, $entityId, $quote, $date, $rate, $source): int {
            $entity = $this->lockEntity($org, $actor, $entityId);
            $quote = strtoupper($quote);
            if (preg_match('/^[A-Z]{3}$/D', $quote) !== 1 || $quote === $entity->currency) {
                throw ValidationException::withMessages(['quote_currency' => __('Enter a different three-letter quote currency.')]);
            }
            $day = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) === 1 ? DateTimeImmutable::createFromFormat('!Y-m-d', $date) : false;
            if ($day === false || $day->format('Y-m-d') !== $date || $date < '0001-01-01' || $date > today()->toDateString()) {
                throw ValidationException::withMessages(['rate_on' => __('Enter a valid rate date, today or earlier.')]);
            }
            $rate = self::canonicalRate($rate);
            $source = self::source($source);
            $entries = $this->entries($org->id, $entityId);
            if ((clone $entries)->where('base_currency', $entity->currency)->where('quote_currency', $quote)->where('rate_on', $date)->exists()) {
                throw ValidationException::withMessages(['quote_currency' => __('This pair and date already have a rate. Open its history to correct it.')]);
            }

            $this->access->authorize($org, $actor);
            $id = (int) $entries->insertGetId([
                'organization_id' => $org->id, 'legal_entity_id' => $entityId, 'purpose' => self::PURPOSE,
                'base_currency' => $entity->currency, 'quote_currency' => $quote, 'rate_on' => $date,
            ]);
            $this->append($org, $actor, $entityId, $id, 1, $rate, $source);
            $this->audit->record($org, $actor, 'finance.reporting_rate.recorded', 'reporting_rate_entry', $id, ['entity_id' => $entityId, 'version' => 1]);

            return $id;
        });
    }

    public function correct(Organization $org, Membership $actor, int $entityId, int $entryId, int $expected, string $rate, string $source): void
    {
        DB::transaction(function () use ($org, $actor, $entityId, $entryId, $expected, $rate, $source): void {
            $this->lockEntity($org, $actor, $entityId);
            $entry = $this->entries($org->id, $entityId)->where('id', $entryId)->lockForUpdate()->first();
            abort_if($entry === null, 404);
            $latest = $this->versions($org->id, $entityId)->where('entry_id', $entryId)->orderByDesc('version')->first();
            if ($latest === null || (int) $latest->id !== $expected) {
                throw ValidationException::withMessages(['expected_version_id' => __('The recorded rate changed. Reopen its history.')]);
            }
            $rate = self::canonicalRate($rate);
            $source = self::source($source);
            $version = (int) $latest->version + 1;

            $this->access->authorize($org, $actor);
            $this->append($org, $actor, $entityId, $entryId, $version, $rate, $source);
            $this->audit->record($org, $actor, 'finance.reporting_rate.corrected', 'reporting_rate_entry', $entryId, ['entity_id' => $entityId, 'version' => $version]);
        });
    }

    /** @return array<string,mixed> */
    public function table(Organization $org, Membership $actor, ?int $entityId, ?int $entryId, int $page, int $historyPage): array
    {
        $this->access->authorize($org, $actor);
        $choices = array_map(self::entity(...), $this->entities->forOrganization($org->id));
        $entity = $entityId === null ? null : $this->entities->find($org->id, $entityId);
        abort_if(($entity === null && $entityId !== null) || ($entity === null && $entryId !== null), 404);
        $data = ['entities' => $choices, 'entity' => null, 'entries' => null, 'selectedEntry' => null, 'history' => [], 'historyCalendar' => null, 'historyPage' => 1, 'historyLastPage' => 1];
        if ($entity === null) {
            return $data;
        }
        $series = $this->entries($org->id, $entity->id);
        $versions = $this->versions($org->id, $entity->id);
        $rows = (clone $series)->orderByDesc('rate_on')->orderByDesc('id')->paginate(20, ['*'], 'page', $page);
        $ids = $rows->getCollection()->pluck('id')->all();
        $latest = (clone $versions)->whereIn('entry_id', $ids)->selectRaw('entry_id, MAX(version) AS version')->groupBy('entry_id');
        /** @var Collection<int|string,stdClass> $current */
        $current = DB::table('reporting_rate_versions as r')->where('r.organization_id', $org->id)->where('r.legal_entity_id', $entity->id)
            ->joinSub($latest, 'latest', static fn ($join) => $join->on('latest.entry_id', '=', 'r.entry_id')->on('latest.version', '=', 'r.version'))
            ->get(['r.*'])->keyBy('entry_id');

        $data['entity'] = self::entity($entity);
        $data['entries'] = $rows->through(static function (stdClass $row) use ($current): array {
            $latestVersion = $current->get($row->id);

            return self::entry($row) + ['latest' => $latestVersion === null ? null : self::version($latestVersion)];
        });
        if ($entryId !== null) {
            $selected = $series->where('id', $entryId)->first();
            abort_if($selected === null, 404);
            $history = $versions->where('entry_id', $entryId)->orderByDesc('version')->paginate(30, ['*'], 'history_page', $historyPage);
            $data['selectedEntry'] = self::entry($selected);
            $data['history'] = $history->through(self::version(...))->items();
            $data['historyPage'] = $history->currentPage();
            $data['historyLastPage'] = $history->lastPage();
            $data['historyCalendar'] = $this->years->resolve($org->id, $entity->id, (string) $selected->rate_on);
        }

        return $data;
    }

    private function lockEntity(Organization $org, Membership $actor, int $entityId): LegalEntitySummary
    {
        $this->access->authorize($org, $actor);
        $entity = $this->entities->lock($org->id, $entityId);
        abort_if($entity === null, 404);
        if ($entity->status !== 'active') {
            throw ValidationException::withMessages(['entity' => __('Choose an active legal entity.')]);
        }

        return $entity;
    }

    private static function canonicalRate(string $rate): string
    {
        if (preg_match('/^[0-9]{1,12}(?:[.][0-9]{1,12})?$/D', $rate) === 1) {
            [$whole, $fraction] = array_pad(explode('.', $rate, 2), 2, '');
            $whole = ltrim($whole, '0');
            $fraction = rtrim($fraction, '0');
            if ($whole !== '' || $fraction !== '') {
                return ($whole === '' ? '0' : $whole).($fraction === '' ? '' : '.'.$fraction);
            }
        }

        throw ValidationException::withMessages(['rate' => __('Enter a positive decimal with up to 12 whole and 12 decimal digits.')]);
    }

    private static function source(string $source): string
    {
        $source = trim($source);
        if ($source === '' || mb_strlen($source) > 320) {
            throw ValidationException::withMessages(['source_reference' => __('Enter a source reference, up to 320 characters.')]);
        }

        return $source;
    }

    private function entries(int $org, int $entity): Builder
    {
        return DB::table('reporting_rate_entries')->where('organization_id', $org)->where('legal_entity_id', $entity)->where('purpose', self::PURPOSE);
    }

    private function versions(int $org, int $entity): Builder
    {
        return DB::table('reporting_rate_versions')->where('organization_id', $org)->where('legal_entity_id', $entity);
    }

    private function append(Organization $org, Membership $actor, int $entity, int $entry, int $version, string $rate, string $source): void
    {
        $this->versions($org->id, $entity)->insert([
            'organization_id' => $org->id, 'legal_entity_id' => $entity, 'entry_id' => $entry,
            'version' => $version, 'rate' => $rate, 'source_reference' => $source, 'recorded_by' => $actor->id, 'recorded_at' => now(),
        ]);
    }

    /** @return array{id:int,name:string,currency:string,status:string} */
    private static function entity(LegalEntitySummary $entity): array
    {
        return ['id' => $entity->id, 'name' => $entity->name, 'currency' => $entity->currency, 'status' => $entity->status];
    }

    /** @return array{id:int,baseCurrency:string,quoteCurrency:string,rateOn:string} */
    private static function entry(stdClass $entry): array
    {
        return ['id' => (int) $entry->id, 'baseCurrency' => (string) $entry->base_currency, 'quoteCurrency' => (string) $entry->quote_currency, 'rateOn' => (string) $entry->rate_on];
    }

    /** @return array{id:int,version:int,rate:string,sourceReference:string,recordedAt:string} */
    private static function version(stdClass $row): array
    {
        return ['id' => (int) $row->id, 'version' => (int) $row->version, 'rate' => (string) $row->rate, 'sourceReference' => (string) $row->source_reference, 'recordedAt' => (string) $row->recorded_at];
    }
}
