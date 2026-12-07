<?php

use App\Http\Controllers\UpgradeController;
use Illuminate\Support\Facades\Route;

// upgrade to v3.0.0
Route::get('/upgrade-to-v3-0-0', [UpgradeController::class, 'upgradeToV3']);

Route::get('upgrade/database', [UpgradeController::class, 'upgradeDatabase']);

Route::get('lang-js', [UpgradeController::class, 'langJs']);
