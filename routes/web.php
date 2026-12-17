<?php

use App\Livewire\OverviewDashboard;
use Illuminate\Support\Facades\Route;

Route::get('/', OverviewDashboard::class)->name('overview');