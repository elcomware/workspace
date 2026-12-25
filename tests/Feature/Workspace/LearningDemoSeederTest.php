<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Learning\Database\Seeders\LearningDatabaseSeeder;
use Tests\TestCase;

final class LearningDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seed_is_local_only_private_reproducible_and_integrated(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $owner = User::factory()->create(['email' => 'test@example.com']);
        $organization = app(BootstrapOrganization::class)->handle($owner, 'Elcomware Studio', 'elcomware-studio');
        $client = User::factory()->create(['email' => 'client@lome-academy.example']);
        config(['learning.verification_base_url' => 'http://localhost']);
        $this->seed(LearningDatabaseSeeder::class);
        $scoped = fn (string $table) => DB::table($table)->where('organization_id', $organization->id);
        $counts = [
            'roots' => $scoped('learning_curriculum_nodes')->whereNull('parent_id')->count(),
            'releases' => $scoped('learning_curriculum_releases')->count(),
            'grants' => $scoped('learning_grants')->count(),
            'assessments' => $scoped('learning_assessment_versions')->count(),
            'sessions' => $scoped('learning_sessions')->count(),
            'completion' => $scoped('learning_completion_records')->count(),
            'notes' => $scoped('learning_lesson_notes')->count(),
        ];
        expect($counts['roots'])->toBe(3)->and($counts['releases'])->toBe(3)->and($counts['grants'])->toBeGreaterThanOrEqual(9)
            ->and($counts['assessments'])->toBe(3)->and($counts['sessions'])->toBeGreaterThanOrEqual(6)
            ->and($counts['completion'])->toBeGreaterThanOrEqual(1)->and($counts['notes'])->toBeGreaterThanOrEqual(1);
        expect($scoped('learning_grants')->where('user_id', $client->id)->count())->toBeGreaterThanOrEqual(3);
        expect($scoped('learning_release_covers')->count())->toBeGreaterThanOrEqual(3);
        expect($scoped('learning_offerings')->where('mode', 'self_paced')->count())->toBe(1);
        $credential = $scoped('learning_credentials')->where('state', 'ready')->sole();
        Storage::disk('local')->assertExists($credential->storage_key);
        $this->seed(LearningDatabaseSeeder::class);
        foreach (['learning_curriculum_releases' => 'releases', 'learning_grants' => 'grants', 'learning_assessment_versions' => 'assessments', 'learning_sessions' => 'sessions', 'learning_completion_records' => 'completion', 'learning_lesson_notes' => 'notes'] as $table => $key) {
            expect($scoped($table)->count())->toBe($counts[$key]);
        }
        $this->withoutVite()->actingAs($client)->get('/portal/learning')->assertOk();
        $this->actingAs($owner)->get('/work/elcomware-studio/learning/reports')->assertOk();
        config(['app.env' => 'production']);
        expect(fn () => app(LearningDatabaseSeeder::class)->run())->toThrow(RuntimeException::class, 'Demo data may only be seeded');
    }
}
