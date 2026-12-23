<?php

namespace App\Enums;

/** Number of employees. */
enum CompanySize: string
{
    case Micro = '1-10';
    case Small = '11-50';
    case Medium = '51-250';
    case Large = '251-1000';
    case Enterprise = '1000+';
}
