<?php

namespace App\Translation;

use RuntimeException;

/**
 * The translation service refused a request for this language pair (for
 * example a language it doesn't offer). Retrying won't help: callers skip
 * the language and go on with the others.
 */
class UnsupportedLanguage extends RuntimeException {}
