<?php

declare(strict_types=1);

use Cs2\AdminsController;
use Cs2\MapsController;
use Cs2\OverviewController;
use Cs2\PlayersController;
use Cs2\PluginsController;
use Cs2\SettingsController;
use Illuminate\Support\Facades\Route;

// /api/client/servers/{server}/extensions/cs2. The panel lets every person of a server through: each action checks its own rights.
Route::get('/here', [OverviewController::class, 'here']);
Route::get('/now', [OverviewController::class, 'now']);
Route::get('/overview', [OverviewController::class, 'overview'])->middleware('throttle:60,1,cs2-overview');
Route::get('/maps', [MapsController::class, 'index']);
Route::get('/players', [PlayersController::class, 'index'])->middleware('throttle:40,1,cs2-people');
Route::get('/settings', [SettingsController::class, 'index']);
Route::get('/plugins', [PluginsController::class, 'index']);
Route::get('/plugins/news', [PluginsController::class, 'news'])->middleware('throttle:10,1,cs2-news');
Route::get('/admins', [AdminsController::class, 'index']);

// The panel counts a limit without a name of its own for all extensions together: used up here, it would shut the pages of others. So each kind has its own.
Route::middleware('throttle:30,1,cs2-server')->group(function (): void {
    Route::post('/restart', [OverviewController::class, 'restart']);
    Route::post('/undo/{change}', [OverviewController::class, 'undo'])->whereNumber('change');
    Route::delete('/jobs/{job}', [OverviewController::class, 'cancel'])->whereNumber('job');
    Route::put('/line', [OverviewController::class, 'line']);
    Route::put('/keep', [OverviewController::class, 'keep']);
});
Route::middleware('throttle:30,1,cs2-maps')->group(function (): void {
    Route::post('/maps', [MapsController::class, 'change']);
    Route::put('/maps/favourites', [MapsController::class, 'favourites']);
    Route::put('/maps/cycle', [MapsController::class, 'cycle']);
});
Route::middleware('throttle:30,1,cs2-players')->group(function (): void {
    Route::post('/players/say', [PlayersController::class, 'say']);
    Route::post('/players/kick', [PlayersController::class, 'kick']);
});
Route::put('/settings', [SettingsController::class, 'save'])->middleware('throttle:30,1,cs2-settings');
Route::middleware('throttle:30,1,cs2-plugins')->group(function (): void {
    Route::post('/plugins/ask', [PluginsController::class, 'ask']);
    Route::post('/plugins/program', [PluginsController::class, 'program']);
    Route::post('/plugins/program/remove', [PluginsController::class, 'drop']);
    Route::post('/plugins/find', [PluginsController::class, 'find']);
    Route::post('/plugins/install', [PluginsController::class, 'install']);
    Route::put('/plugins/turn', [PluginsController::class, 'turn']);
    Route::post('/plugins/delete', [PluginsController::class, 'delete']);
    Route::post('/plugins/upload', [PluginsController::class, 'upload']);
    Route::post('/plugins/forget', [PluginsController::class, 'forget']);
});
Route::middleware('throttle:30,1,cs2-admins')->group(function (): void {
    Route::post('/admins/account', [AdminsController::class, 'account']);
    Route::put('/admins', [AdminsController::class, 'save']);
});
