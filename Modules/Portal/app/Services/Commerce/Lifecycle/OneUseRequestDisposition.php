<?php

namespace Modules\Portal\Services\Commerce\Lifecycle;

/** Candidate means further current authorization and atomic claim required, never a grant or job. */
enum OneUseRequestDisposition: string
{
    case ReservationCandidate = 'reservation_candidate';
    case RetrySameCandidate = 'retry_same_candidate';
    case ReturnExisting = 'return_existing';
    case ReviewRequired = 'review_required';
    case Conflict = 'conflict';
}
