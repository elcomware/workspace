<?php

namespace App\Contracts\Finance;

enum ReceivingMethod: string
{
    case Bank = 'bank';
    case MobileMoney = 'mobile_money';
}
