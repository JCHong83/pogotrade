<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

// Live inbox updates for everyone in a company.
Broadcast::channel('company.{companyId}', fn (User $user, int $companyId) => $user->companies()->whereKey($companyId)->exists());
