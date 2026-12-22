<?php

namespace Tests\Feature\Workspace\Integrations;

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Media\MediaSpaces;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Modules\Integrations\Models\GoogleDriveConnection;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaVersion;
use Modules\Media\Services\LibraryIngest;
use Modules\Media\Services\MediaStorage;
use Modules\Media\Services\PublicCopies;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

final class GoogleDriveCopyTest extends TestCase
{
    use RefreshDatabase;

    private const string PDF = "%PDF-1.4\nSynthetic public handbook\n%%EOF";

    private const string GENERATE = 'https://www.googleapis.com/drive/v3/files/generateIds';

    private const string UPLOAD = 'https://www.googleapis.com/upload/drive/v3/files';

    private const string REMOTE = 'synthetic-drive-file';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        Storage::fake(MediaStorage::PRIVATE_DISK);
        Storage::fake(MediaStorage::PUBLIC_DISK);
        config([
            'app.url' => 'https://workspace.example.test',
            'integrations-google.client_id' => 'synthetic-drive-client',
            'integrations-google.client_secret' => 'synthetic-secret',
            'integrations-google.redirect_uri' => 'https://workspace.example.test/integrations/connections/google/callback',
        ]);
    }

    public function test_copy_requires_selection_and_named_destination_and_repeats_without_another_upload(): void
    {
        [$owner, $org, $member, $library] = $this->workspace('pilot-main');
        $version = $this->document($org, $member, $library);
        $connection = $this->connection($org);
        Http::fake([
            self::GENERATE.'*' => Http::response(['ids' => [self::REMOTE]]),
            self::UPLOAD.'?*' => Http::response($this->metadata()),
        ]);
        $base = $this->endpoint($org);
        $this->actingAs($owner)->getJson($base.'/documents')->assertOk()
            ->assertExactJson(['documents' => [['versionId' => $version->id, 'name' => 'guide.pdf', 'title' => 'Guide', 'bytes' => strlen(self::PDF)]],
                'destination' => 'fixture-drive@example.test', 'connectionRevision' => 5]);
        Http::assertNothingSent();
        $this->postJson($base.'/copies', ['versionId' => $version->id])->assertUnprocessable();
        $this->postJson($base.'/copies', ['versionId' => $version->id, 'connectionRevision' => 4])->assertConflict();
        Http::assertNothingSent();
        $this->copy($org, $version)->assertOk()->assertExactJson(['state' => 'copied']);
        $this->copy($org, $version)->assertOk()->assertExactJson(['state' => 'copied']);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), self::UPLOAD.'?')
            && str_contains($request->url(), 'ignoreDefaultVisibility=true')
            && $request->hasHeader('Authorization', 'Bearer fixture-access')
            && str_contains($request->body(), self::PDF)
            && str_contains($request->body(), '"id":"'.self::REMOTE.'"')
            && ! str_contains($request->body(), '"parents"'));
        $this->assertDatabaseHas('google_drive_copies', ['organization_id' => $org->id, 'version_id' => $version->id,
            'asset_id' => $version->asset_id, 'remote_id' => self::REMOTE, 'sha256' => hash('sha256', self::PDF)]);
        $this->assertSame(1, DB::table('audit_events')->where('organization_id', $org->id)->where('action', 'integration.google_file_copied')->count());
        $this->assertSame('fixture-access', $connection->fresh()?->access_token);
    }

    public function test_missing_manager_library_role_tenant_clean_bytes_and_expiry_all_fail_before_provider(): void
    {
        [$owner, $org, $member, $library] = $this->workspace('pilot-private');
        [$foreignOwner, $foreign, $foreignMember, $foreignLibrary] = $this->workspace('pilot-foreign');
        $published = $this->document($org, $member, $library);
        $unpublished = $this->document($org, $member, $library, 'Unpublished', false);
        $foreignVersion = $this->document($foreign, $foreignMember, $foreignLibrary);
        $ordinary = User::factory()->create();
        app(OrganizationProvisioning::class)->addMember($org, $ordinary, 'Ordinary', 'member', $member);
        $connection = $this->connection($org);
        Http::fake();

        $this->actingAs($ordinary)->getJson($this->endpoint($org).'/documents')->assertForbidden();
        $this->copy($org, $published)->assertForbidden();
        $this->actingAs($foreignOwner)->getJson($this->endpoint($org).'/documents')->assertNotFound();
        $this->actingAs($owner);
        $this->copy($org, $unpublished)->assertNotFound();
        $this->copy($org, $foreignVersion)->assertNotFound();
        DB::table('assets')->where('id', $published->asset_id)->update(['scan_status' => 'pending']);
        $this->copy($org, $published)->assertNotFound();
        DB::table('assets')->where('id', $published->asset_id)->update(['scan_status' => 'clean']);
        $path = (string) DB::table('media_public_copies')->where('version_id', $published->id)->value('public_path');
        Storage::disk(MediaStorage::PUBLIC_DISK)->put($path, str_repeat('x', strlen(self::PDF)));
        $this->copy($org, $published)->assertNotFound();
        Storage::disk(MediaStorage::PUBLIC_DISK)->put($path, self::PDF);
        $connection->update(['access_expires_at' => now()->subSecond()]);
        $this->copy($org, $published)->assertConflict();
        Http::assertNothingSent();
        $this->assertDatabaseCount('google_drive_copies', 0);
    }

    public function test_unknown_outcome_reuses_drive_id_and_conflict_is_only_complete_after_exact_checksum(): void
    {
        [$owner, $org, $member, $library] = $this->workspace('pilot-retry');
        $version = $this->document($org, $member, $library);
        $this->connection($org);
        $providerFiles = [];
        Http::fake([
            self::GENERATE.'*' => Http::sequence()->push(['ids' => [self::REMOTE]]),
            self::UPLOAD.'?*' => function (Request $request) use (&$providerFiles) {
                $body = $request->body();
                $this->assertStringContainsString('"id":"'.self::REMOTE.'"', $body);
                $metadata = json_decode(explode("\r\n", $body)[3] ?? '', true, flags: JSON_THROW_ON_ERROR);
                $this->assertIsArray($metadata);
                $this->assertSame('application/pdf', $metadata['mimeType'] ?? null);
                if (isset($providerFiles[self::REMOTE])) {
                    return Http::response([], 409);
                }
                $providerFiles[self::REMOTE] = $this->metadata();

                // Drive stored the bytes, but the first response was lost.
                return Http::response([], 503);
            },
            'https://www.googleapis.com/drive/v3/files/'.self::REMOTE.'?*' => Http::sequence()
                ->push(array_replace($this->metadata(), ['sha256Checksum' => str_repeat('a', 64)]))
                ->push($this->metadata()),
        ]);
        $this->actingAs($owner);
        $this->copy($org, $version)->assertStatus(503);
        $this->copy($org, $version)->assertStatus(503);
        $this->assertDatabaseHas('google_drive_copies', ['remote_id' => self::REMOTE, 'completed_at' => null]);
        $this->copy($org, $version)->assertOk();
        $this->copy($org, $version)->assertOk();
        $this->assertDatabaseCount('google_drive_copies', 1);
        $this->assertSame([self::REMOTE => $this->metadata()], $providerFiles);
        Http::assertSentCount(6);
    }

    public function test_withdrawal_or_changed_destination_before_upload_prevents_sending_bytes(): void
    {
        [$owner, $org, $member, $library] = $this->workspace('pilot-race');
        $version = $this->document($org, $member, $library);
        $connection = $this->connection($org);
        $this->actingAs($owner);
        Http::fake([
            self::GENERATE.'*' => function () use ($version) {
                $item = MediaItem::query()->findOrFail($version->item_id);
                app(PublicCopies::class)->withdraw($item);

                return Http::response(['ids' => [self::REMOTE]]);
            },
        ]);
        $this->copy($org, $version)->assertNotFound();
        Http::assertSentCount(1);
        $new = $this->document($org, $member, $library, 'New version');
        Http::fake([
            self::GENERATE.'*' => function () use ($connection) {
                $connection->increment('generation');

                return Http::response(['ids' => [self::REMOTE]]);
            },
        ]);
        $this->copy($org, $new)->assertConflict();
        Http::assertSentCount(1);
    }

    public function test_integration_role_does_not_bypass_library_access_and_revocation_requires_reconnect(): void
    {
        [$owner, $org, $member, $library] = $this->workspace('pilot-access');
        $version = $this->document($org, $member, $library);
        $manager = User::factory()->create();
        app(OrganizationProvisioning::class)->addMember($org, $manager, 'Operations', 'operations_officer', $member);
        $connection = $this->connection($org);
        Http::fake([self::GENERATE.'*' => Http::response([], 401)]);

        $this->actingAs($manager)->getJson($this->endpoint($org).'/documents')->assertOk()->assertJsonPath('documents', []);
        $this->copy($org, $version)->assertNotFound();
        Http::assertNothingSent();
        $this->actingAs($owner);
        $this->copy($org, $version)->assertConflict();
        $this->assertNull($connection->fresh()?->access_token);
        $this->getJson($this->endpoint($org))->assertOk()->assertJsonPath('state', 'reauthorization_required');
        $this->copy($org, $version)->assertConflict();
        Http::assertSentCount(1);
    }

    /** @return array{User, Organization, Membership, MediaLibrary} */
    private function workspace(string $slug): array
    {
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Test office', $slug);
        $member = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
        app(MediaSpaces::class)->syncOrganizationSpaces($org->id, $member->id);
        $library = MediaLibrary::query()->where('organization_id', $org->id)->where('code', 'website')->sole();

        return [$owner, $org, $member, $library];
    }

    private function document(Organization $org, Membership $member, MediaLibrary $library, string $title = 'Guide', bool $publish = true): MediaVersion
    {
        $pdf = $title === 'Guide' ? self::PDF : self::PDF."\n".$title;
        $item = app(LibraryIngest::class)->file($org, $library, 'Downloads', $member, $title, 'guide.pdf', $pdf)['item'];
        if ($publish) {
            app(PublicCopies::class)->publish($item);
        }

        return MediaVersion::query()->findOrFail($item->current_version_id);
    }

    private function connection(Organization $org): GoogleDriveConnection
    {
        return GoogleDriveConnection::create([
            'organization_id' => $org->id, 'generation' => 5, 'subject' => 'fixture-subject',
            'account_email' => 'fixture-drive@example.test', 'access_token' => 'fixture-access',
            'refresh_token' => 'fixture-refresh', 'access_expires_at' => now()->addMinutes(10), 'verified_at' => now(),
        ]);
    }

    public function test_same_filename_documents_remain_distinguishable_and_only_selected_bytes_are_copied(): void
    {
        [$owner, $org, $member, $library] = $this->workspace('pilot-filenames');
        $first = $this->document($org, $member, $library, 'Visitor guide');
        $second = $this->document($org, $member, $library, 'Volunteer guide');
        $selectedBytes = self::PDF."\nVolunteer guide";
        $this->connection($org);
        Http::fake([
            self::GENERATE.'*' => Http::response(['ids' => [self::REMOTE]]),
            self::UPLOAD.'?*' => Http::response(array_replace($this->metadata(), [
                'size' => (string) strlen($selectedBytes), 'sha256Checksum' => hash('sha256', $selectedBytes),
            ])),
        ]);
        $this->actingAs($owner)->getJson($this->endpoint($org).'/documents')->assertOk()->assertJsonPath('documents', [
            ['versionId' => $second->id, 'name' => 'guide.pdf', 'title' => 'Volunteer guide', 'bytes' => strlen($selectedBytes)],
            ['versionId' => $first->id, 'name' => 'guide.pdf', 'title' => 'Visitor guide', 'bytes' => strlen(self::PDF."\nVisitor guide")],
        ]);
        $this->copy($org, $second)->assertOk();
        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), self::UPLOAD.'?')
            && str_contains($request->body(), $selectedBytes)
            && ! str_contains($request->body(), 'Visitor guide'));
        Http::assertSentCount(2);
    }

    public function test_published_word_package_is_copied_as_original_binary_without_conversion(): void
    {
        [$owner, $org, $member, $library] = $this->workspace('pilot-word');
        $path = tempnam(sys_get_temp_dir(), 'drive-word-fixture-');
        $this->assertIsString($path);
        try {
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($path, \ZipArchive::OVERWRITE));
            $this->assertTrue($zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>'));
            $this->assertTrue($zip->addFromString('_rels/.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>'));
            $this->assertTrue($zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Synthetic handout</w:t></w:r></w:p></w:body></w:document>'));
            $this->assertTrue($zip->close());
            $bytes = file_get_contents($path);
            $this->assertIsString($bytes);
        } finally {
            unlink($path);
        }
        $item = app(LibraryIngest::class)->file($org, $library, 'Downloads', $member, 'Word guide', 'handout.docx', $bytes)['item'];
        app(PublicCopies::class)->publish($item);
        $version = MediaVersion::query()->findOrFail($item->current_version_id);
        $this->connection($org);
        $mime = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
        Http::fake([
            self::GENERATE.'*' => Http::response(['ids' => [self::REMOTE]]),
            self::UPLOAD.'?*' => Http::response(array_replace($this->metadata(), [
                'mimeType' => $mime, 'size' => (string) strlen($bytes), 'sha256Checksum' => hash('sha256', $bytes),
            ])),
        ]);
        $this->actingAs($owner);
        $this->copy($org, $version)->assertOk();
        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), self::UPLOAD.'?')
            && str_contains($request->body(), 'Content-Type: '.$mime)
            && str_contains($request->body(), $bytes)
            && ! str_contains($request->body(), 'application/vnd.google-apps.document'));
        Http::assertSentCount(2);
    }

    private function endpoint(Organization $org): string
    {
        return "/work/{$org->slug}/integrations/connections/google";
    }

    /** @return TestResponse<Response> */
    private function copy(Organization $org, MediaVersion $version): TestResponse
    {
        return $this->postJson($this->endpoint($org).'/copies', ['versionId' => $version->id, 'connectionRevision' => 5]);
    }

    /** @return array{id: string, mimeType: string, size: string, sha256Checksum: string, trashed: bool} */
    private function metadata(): array
    {
        return ['id' => self::REMOTE, 'mimeType' => 'application/pdf', 'size' => (string) strlen(self::PDF),
            'sha256Checksum' => hash('sha256', self::PDF), 'trashed' => false];
    }
}
