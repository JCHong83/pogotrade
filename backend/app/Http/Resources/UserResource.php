<?php

namespace App\Http\Resources;

use App\Models\User;
use App\Search\Ai\AiSearch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'email_verified' => $this->hasVerifiedEmail(),
            'pending_email' => $this->pending_email,
            'locale' => $this->locale,
            'role' => $this->role,
            // Whether the AI search toggle works for this person, and searches left this month.
            'ai_search' => app(AiSearch::class)->stateFor($this->resource),
            'created_at' => $this->created_at,
        ];
    }
}
