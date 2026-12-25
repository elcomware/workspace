<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ProviderCaptureMigrationCompatibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_sqlite_rebuild_preserves_the_existing_normalized_partial_reference_index(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('SQLite table reconstruction regression.');
        }
        $index = DB::selectOne("SELECT sql FROM sqlite_master WHERE type = 'index' AND name = 'payments_external_reference_unique'");
        $this->assertNotNull($index);
        expect(strtolower($index->sql))->toContain('lower(trim(external_reference))', "where external_reference is not null and trim(external_reference) <> ''");
        $sourceIndex = DB::selectOne("SELECT sql FROM sqlite_master WHERE type = 'index' AND name = 'payments_capture_once'");
        $this->assertNotNull($sourceIndex);
        expect(strtolower($sourceIndex->sql))->toContain('organization_id', 'provider_capture_posting_id');
    }
}
