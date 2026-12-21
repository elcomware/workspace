<?php

namespace Modules\People\Actions;

use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\People\Models\Application;
use Modules\People\Models\Candidate;
use Modules\People\Models\HiringStage;
use Modules\People\Models\Vacancy;

final class SubmitApplication
{
    /** @param array{full_name: string, email: string, phone: string|null, experience?: string|null, portfolio?: string|null} $data */
    public function handle(Organization $organization, Vacancy $vacancy, array $data): Application
    {
        if ($vacancy->organization_id !== $organization->id) {
            abort(404);
        }

        $firstStage = HiringStage::query()
            ->where('organization_id', $organization->id)
            ->where('vacancy_id', $vacancy->id)
            ->orderBy('position')
            ->first();

        if (! $firstStage instanceof HiringStage) {
            throw ValidationException::withMessages(['vacancy' => 'Vacancy has no hiring stages configured.']);
        }

        $email = strtolower(trim($data['email']));

        return DB::transaction(function () use ($organization, $vacancy, $firstStage, $data, $email): Application {
            $candidate = Candidate::query()
                ->where('organization_id', $organization->id)
                ->where('email', $email)
                ->first();

            if (! $candidate instanceof Candidate) {
                $candidate = Candidate::create([
                    'organization_id' => $organization->id,
                    'full_name' => trim($data['full_name']),
                    'email' => $email,
                    'phone' => $data['phone'] !== null && trim($data['phone']) !== '' ? trim($data['phone']) : null,
                    'consent_at' => now(),
                    'retain_until' => now()->addYear()->toDateString(),
                ]);
            }

            return Application::query()->firstOrCreate(
                [
                    'organization_id' => $organization->id,
                    'vacancy_id' => $vacancy->id,
                    'candidate_id' => $candidate->id,
                ],
                [
                    'stage_id' => $firstStage->id,
                    'cv_id' => null,
                    'experience' => $data['experience'] ?? null,
                    'portfolio' => $data['portfolio'] ?? null,
                    'applied_at' => now(),
                    'outcome' => null,
                    'decision_id' => null,
                ],
            );
        });
    }
}
