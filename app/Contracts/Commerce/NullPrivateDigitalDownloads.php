<?php

namespace App\Contracts\Commerce;

use App\Models\Organization;
use App\Models\User;

final class NullPrivateDigitalDownloads implements PrivateDigitalDownloads
{
    public function prepare(Organization $organization, User $buyer, int $grantId): ?PreparedPrivateDownload
    {
        return null;
    }
}
