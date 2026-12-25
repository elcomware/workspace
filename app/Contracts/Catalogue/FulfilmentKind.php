<?php

namespace App\Contracts\Catalogue;

enum FulfilmentKind: string
{
    case Service = 'service';
    case Software = 'software';
    case Premium = 'premium';
    case Template = 'template';
    case Generation = 'generation';
}
