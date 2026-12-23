<?php

namespace App\Enums;

enum ReportReason: string
{
    case Spam = 'spam';
    case Fraud = 'fraud';
    case Abuse = 'abuse';
    case Other = 'other';
}
