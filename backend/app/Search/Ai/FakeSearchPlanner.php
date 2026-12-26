<?php

namespace App\Search\Ai;

/**
 * For local development and tests, without an AI service: one group per
 * " + "-separated part of the query, searching its words as typed
 * ("coffee roaster + espresso machines" gives two groups).
 */
class FakeSearchPlanner implements SearchPlanner
{
    public function plan(string $query, string $locale): ?SearchPlan
    {
        $groups = array_map(
            fn (string $part) => ['label' => trim($part), 'terms' => [trim($part)]],
            array_filter(explode('+', $query), fn (string $part) => trim($part) !== ''),
        );

        return SearchPlan::fromArray(['groups' => array_values($groups)]);
    }
}
