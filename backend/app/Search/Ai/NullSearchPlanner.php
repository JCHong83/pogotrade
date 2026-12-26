<?php

namespace App\Search\Ai;

/** AI search switched off. */
class NullSearchPlanner implements SearchPlanner
{
    public function plan(string $query, string $locale): ?SearchPlan
    {
        return null;
    }
}
