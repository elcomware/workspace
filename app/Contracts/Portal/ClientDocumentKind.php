<?php

namespace App\Contracts\Portal;

enum ClientDocumentKind: string
{
    case Certificate = 'certificate';
    case Completion = 'completion';
    case Transcript = 'transcript';
    case Deliverable = 'deliverable';
    case Invoice = 'invoice';
    case Receipt = 'receipt';
    case Generated = 'generated';
}
