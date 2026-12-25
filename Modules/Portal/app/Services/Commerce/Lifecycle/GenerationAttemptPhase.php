<?php

namespace Modules\Portal\Services\Commerce\Lifecycle;

/** Pure phase vocabulary, not a stored or actually dispatched generation. */
enum GenerationAttemptPhase: string
{
    case Reserved = 'reserved';
    case Running = 'running';
    case Uncertain = 'uncertain';
    case ConfirmedNoOutput = 'confirmed_no_output';
    case Completed = 'completed';
}
