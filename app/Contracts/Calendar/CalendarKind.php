<?php

namespace App\Contracts\Calendar;

enum CalendarKind: string
{
    case Delivery = 'delivery';
    case Goal = 'goal';
    case Marketing = 'marketing';
    case Personal = 'personal';
}
