<?php

namespace App\Search\Ai;

interface SearchPlanner
{
    /**
     * Turns a description of what someone is looking for into directory searches.
     *
     * @param  string  $locale  the interface language of the person searching
     * @return SearchPlan|null the plan, or null when AI search is switched off
     *
     * @throws AiSearchFailed when the AI service fails or gives no usable answer
     */
    public function plan(string $query, string $locale): ?SearchPlan;
}
