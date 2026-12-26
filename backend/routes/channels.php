<?php

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

// Live inbox updates for everyone in a company.
Broadcast::channel('company.{companyId}', fn (User $user, int $companyId) => $user->companies()->whereKey($companyId)->exists());

// A conversation's chat: messages, translations and rooms as they happen, plus
// typing signals between browsers. Members of either company may listen.
Broadcast::channel('conversation.{conversationId}', fn (User $user, int $conversationId) => Conversation::find($conversationId)?->sideOf($user) !== null);
