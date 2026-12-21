<?php

namespace Modules\People\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\People\Models\HiringStage;
use Modules\People\Models\Position;
use Modules\People\Models\Vacancy;

final class OpenVacancy
{
    /** @var array<int, string> */
    private const array DEFAULT_STAGES = ['Screening', 'Interview', 'Offer'];

    public function __construct(private readonly AuditTrail $audit) {}

    /** @param array{position_id: int, closes_at: string|null, status: string} $data */
    public function handle(Organization $organization, Membership $actor, array $data): Vacancy
    {
        if (! Position::query()->where('organization_id', $organization->id)->whereKey($data['position_id'])->exists()) {
            throw ValidationException::withMessages(['position_id' => 'Selected position does not belong to this organisation.']);
        }

        return DB::transaction(function () use ($organization, $actor, $data): Vacancy {
            $vacancy = Vacancy::create([
                'organization_id' => $organization->id,
                'position_id' => $data['position_id'],
                'owner_id' => $actor->id,
                'opens_at' => now(),
                'closes_at' => $data['closes_at'] !== null && trim($data['closes_at']) !== '' ? Carbon::parse($data['closes_at']) : null,
                'status' => trim($data['status']),
                'publication_id' => null,
            ]);

            foreach (self::DEFAULT_STAGES as $i => $stageName) {
                HiringStage::create([
                    'organization_id' => $organization->id,
                    'vacancy_id' => $vacancy->id,
                    'name' => $stageName,
                    'position' => $i + 1,
                ]);
            }

            $this->audit->record($organization, $actor, 'people.vacancy.opened', 'vacancy', $vacancy->id, [
                'position_id' => $vacancy->position_id,
            ]);

            return $vacancy;
        });
    }
}
