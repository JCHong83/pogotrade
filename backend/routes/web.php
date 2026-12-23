<?php

use Illuminate\Support\Facades\Route;

// The backend is an API. The web frontend lives in the Next.js app.
Route::get('/', fn () => ['name' => config('app.name'), 'api' => url('/api/v1')]);
