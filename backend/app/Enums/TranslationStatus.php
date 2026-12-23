<?php

namespace App\Enums;

/** Where the text of a translatable field in one language came from. */
enum TranslationStatus: string
{
    /** Written by the company in its own (source) language. */
    case Original = 'original';
    /** Machine-translated from the source language; refreshed when the source changes. */
    case Machine = 'machine';
    /** Written or corrected by the company; never overwritten by machine translation. */
    case Edited = 'edited';
}
