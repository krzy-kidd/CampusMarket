<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->away((string) config('campus.frontend_url')))
    ->name('home');
