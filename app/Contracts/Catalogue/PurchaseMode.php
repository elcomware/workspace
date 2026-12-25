<?php

namespace App\Contracts\Catalogue;

enum PurchaseMode: string
{
    case Enquiry = 'enquiry';
    case FixedRequest = 'fixed_request';
    case Digital = 'digital';
}
