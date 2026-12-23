<?php

namespace App\Enums;

/** Why a company gets in touch: shown to the recipient with the request. */
enum ContactPurpose: string
{
    case Buying = 'buying';
    case Supplying = 'supplying';
    case Distribution = 'distribution';
    case Partnership = 'partnership';
    case Investment = 'investment';
    case Other = 'other';
}
