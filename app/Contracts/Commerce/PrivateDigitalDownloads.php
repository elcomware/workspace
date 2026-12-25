<?php

namespace App\Contracts\Commerce;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullPrivateDigitalDownloads::class)]
interface PrivateDigitalDownloads
{
    /** Prepare verified same bytes after fresh authority, for immediate private attachment delivery only. No URL or storage path. */
    public function prepare(Organization $organization, User $buyer, int $grantId): ?PreparedPrivateDownload;
}
