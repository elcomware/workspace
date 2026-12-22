<?php

namespace Modules\Integrations\Services\Google;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Media\PublishedWebsiteDocuments;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Modules\Integrations\Models\GoogleDriveConnection;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class GoogleDriveCopies
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly AuditTrail $audit,
        private readonly PublishedWebsiteDocuments $documents,
        private readonly GoogleDriveOAuth $oauth,
        private readonly GoogleDriveUpload $upload,
    ) {}

    /** @return array{documents: list<array{versionId: int, name: string, title: string, bytes: int}>, destination: string, connectionRevision: int} */
    public function choices(Organization $org, int $userId): array
    {
        [$user] = $this->manager($org, $userId);

        $connection = $this->connection($org);
        $destination = $connection->account_email;
        abort_unless(is_string($destination), 409);

        return [
            'documents' => $this->documents->choices($user, $org->id),
            'destination' => $destination,
            'connectionRevision' => $connection->generation,
        ];
    }

    public function copy(Organization $org, int $userId, int $versionId, int $expectedGeneration): void
    {
        [$user] = $this->manager($org, $userId);
        $connection = $this->connection($org);
        abort_unless($connection->generation === $expectedGeneration, 409);
        $subject = $connection->subject;
        $token = $connection->access_token;
        abort_unless(is_string($subject) && is_string($token), 409);

        // Do not even allocate a Drive id before authorizing the selected,
        // immutable publication. Re-open it after allocation before uploading.
        $document = $this->documents->read($user, $org->id, $versionId);
        abort_if($document === null, 404);
        $receipt = $this->receipt($org, $subject, $versionId)->first();

        try {
            if ($receipt === null) {
                $id = $this->upload->allocate($token);
                $this->manager($org, $userId);
                abort_unless($this->connection($org)->generation === $connection->generation, 409);
                DB::table('google_drive_copies')->insertOrIgnore([
                    'organization_id' => $org->id, 'subject' => $subject, 'version_id' => $versionId,
                    'asset_id' => $document->assetId, 'sha256' => $document->sha256, 'remote_id' => $id,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $receipt = $this->receipt($org, $subject, $versionId)->first();
            }

            abort_unless($receipt !== null && is_string($receipt->remote_id), 409);
            [$actorUser, $actor] = $this->manager($org, $userId);
            $document = $this->documents->read($actorUser, $org->id, $versionId);
            abort_unless($document !== null && $document->assetId === (int) $receipt->asset_id && $document->sha256 === $receipt->sha256, 404);
            abort_unless($this->connection($org)->generation === $connection->generation, 409);
            if ($receipt->completed_at !== null) {
                return;
            }

            $this->upload->upload($token, $receipt->remote_id, $document);
            DB::transaction(function () use ($org, $subject, $versionId, $actor, $receipt): void {
                $updated = $this->receipt($org, $subject, $versionId)->whereNull('completed_at')
                    ->update(['completed_at' => now(), 'updated_at' => now()]);
                if ($updated === 1) {
                    $this->audit->record($org, $actor, 'integration.google_file_copied', 'google_drive_copy', (int) $receipt->id);
                }
            });
        } catch (ConnectionException) {
            abort(503);
        } catch (HttpExceptionInterface $failure) {
            if ($failure->getStatusCode() === 401) {
                GoogleDriveConnection::query()->where('organization_id', $org->id)->where('generation', $connection->generation)
                    ->update(['access_token' => null, 'access_expires_at' => now()]);
                abort(409);
            }

            throw $failure;
        }
    }

    /** @return array{User, Membership} */
    private function manager(Organization $org, int $userId): array
    {
        $user = User::query()->find($userId);
        abort_unless($user instanceof User && $this->access->hasPermission($user, $org, 'integrations.manage'), 403);
        $member = $this->access->activeMembership($user, $org);
        abort_unless($member instanceof Membership, 403);

        return [$user, $member];
    }

    private function connection(Organization $org): GoogleDriveConnection
    {
        abort_unless($this->oauth->configured(), 409);
        $connection = GoogleDriveConnection::query()->where('organization_id', $org->id)->first();
        abort_unless($connection instanceof GoogleDriveConnection && $connection->access_expires_at?->greaterThan(now()->addSeconds(30)) === true, 409);

        return $connection;
    }

    private function receipt(Organization $org, string $subject, int $versionId): Builder
    {
        return DB::table('google_drive_copies')->where('organization_id', $org->id)->where('subject', $subject)->where('version_id', $versionId);
    }
}
