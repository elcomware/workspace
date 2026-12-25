<?php

namespace Modules\Media\Services\Contracts;

use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Commerce\PreparedPrivateDownload;
use App\Contracts\Commerce\PrivateDigitalDeliveryAuthority;
use App\Contracts\Commerce\PrivateDigitalDeliveryWitness;
use App\Contracts\Commerce\PrivateDigitalDownloads;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Modules\Media\Services\DigitalReleases\PrivateReleaseEligibility;
use Modules\Media\Services\DigitalReleases\PrivateReleaseFacts;

/** Private same-byte preparation, not a public endpoint or grant authority. */
final class PrivateDigitalDownloadPreparation implements PrivateDigitalDownloads
{
    private const int MAX_LIMIT = 512 * 1024 * 1024;

    private const array DOCUMENT_FORMATS = [
        'application/pdf' => 'pdf',
        'application/zip' => 'zip',
        'application/x-zip-compressed' => 'zip',
        'text/plain' => 'txt',
        'text/csv' => 'csv',
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
    ];

    private const array SOFTWARE_FORMATS = [
        'application/x-msdownload' => 'exe',
        'application/vnd.microsoft.portable-executable' => 'exe',
        'application/x-msi' => 'msi',
        'application/x-apple-diskimage' => 'dmg',
        'application/x-debian-package' => 'deb',
        'application/x-rpm' => 'rpm',
    ];

    private const array SOFTWARE_EXTENSIONS = ['exe', 'msi', 'dmg', 'deb', 'rpm', 'appimage', 'bin'];

    public function __construct(private readonly PrivateDigitalDeliveryAuthority $authority, private readonly PrivateReleaseEligibility $eligibility, private readonly DigitalReleaseDirectory $releases) {}

    public function prepare(Organization $organization, User $buyer, int $grantId): ?PreparedPrivateDownload
    {
        if ($grantId < 1 || Auth::guard('web')->id() !== $buyer->id || ! $buyer->hasVerifiedEmail()) {
            return null;
        }
        $maxBytes = filter_var(config('commerce-delivery.max_bytes'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MAX_LIMIT]]);
        if ($maxBytes === false) {
            return null;
        }
        $witness = $this->authority->current($organization, $buyer, $grantId);
        if (! $this->validWitness($witness, $organization, $buyer, $grantId) || $witness === null) {
            return null;
        }
        $facts = $this->releases->resolvePinned($witness->release);
        if ($facts === null || $facts->asset->bytes > $maxBytes || $facts->evidence->bytes > $maxBytes) {
            return null;
        }
        $format = $this->format($witness, $facts);
        if ($format === null || ! $this->eligibility->verifiesBytes($facts->evidence)) {
            return null;
        }
        $spool = $this->eligibility->prepareVerifiedBytes($facts->asset, $maxBytes);
        if ($spool === null) {
            return null;
        }
        $prepared = false;
        try {
            // Do not hold DB locks across storage I/O. Re-resolve both live authorities after it.
            $current = $this->authority->current($organization, $buyer, $grantId);
            if ($current === null || ! $witness->matches($current) || $this->releases->resolvePinned($witness->release) === null) {
                return null;
            }
            $download = new PreparedPrivateDownload($spool, $witness->release->bytes, $format[0], 'download.'.$format[1]);
            $prepared = true;

            return $download;
        } finally {
            if (! $prepared) {
                fclose($spool);
            }
        }
    }

    private function validWitness(?PrivateDigitalDeliveryWitness $witness, Organization $organization, User $buyer, int $grantId): bool
    {
        return $witness !== null && $witness->organizationId === $organization->id && $witness->buyerUserId === $buyer->id
            && $witness->grantId === $grantId && $witness->orderId > 0 && $witness->lineId > 0 && $witness->generation > 0
            && $witness->release->organizationId === $organization->id
            && in_array($witness->fulfilment, [FulfilmentKind::Software, FulfilmentKind::Template], true);
    }

    /** @return array{string,string}|null */
    private function format(PrivateDigitalDeliveryWitness $witness, PrivateReleaseFacts $facts): ?array
    {
        $mime = strtolower($witness->release->mediaType);
        if (isset(self::DOCUMENT_FORMATS[$mime])) {
            return [$mime, self::DOCUMENT_FORMATS[$mime]];
        }
        if ($witness->fulfilment !== FulfilmentKind::Software) {
            return null;
        }
        if (isset(self::SOFTWARE_FORMATS[$mime])) {
            return ['application/octet-stream', self::SOFTWARE_FORMATS[$mime]];
        }
        $extension = strtolower(pathinfo($facts->asset->original_name, PATHINFO_EXTENSION));

        return $mime === 'application/octet-stream' && in_array($extension, self::SOFTWARE_EXTENSIONS, true)
            ? ['application/octet-stream', $extension] : null;
    }
}
