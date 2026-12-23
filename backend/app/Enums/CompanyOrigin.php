<?php

namespace App\Enums;

enum CompanyOrigin: string
{
    /** Created on the platform by the company's own team. */
    case Registered = 'registered';

    /** Loaded from public sources; unowned until someone claims it. */
    case Imported = 'imported';
}
