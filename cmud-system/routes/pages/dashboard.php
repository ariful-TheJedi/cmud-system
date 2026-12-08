<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/dashboard', fn () => Inertia::render('dashboard'))
    ->middleware('page-access:dashboard,overview')
    ->name('dashboard');
