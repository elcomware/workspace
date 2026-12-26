<?php

namespace App\Contracts\Portal;

enum ClientDocumentKind: string
{
    case Certificate = 'certificate';
    case Completion = 'completion';
    case Transcript = 'transcript';
    case Deliverable = 'deliverable';
    case Invoice = 'invoice';
    case Purchase = 'purchase';
    case Receipt = 'receipt';
    case Generated = 'generated';
}
