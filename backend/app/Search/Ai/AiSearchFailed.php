<?php

namespace App\Search\Ai;

use RuntimeException;

/** The AI service failed or gave no usable answer; nothing is charged. */
class AiSearchFailed extends RuntimeException {}
