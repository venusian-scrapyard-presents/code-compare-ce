<?php

use App\Main\Controllers\HomeController;
use App\Main\Controllers\SettingsController;
use Surface\Toolkits\Navigation\ToolkitPageRoute as Route;

Route::get('/', [HomeController::class, 'index']);
Route::get('/settings', [SettingsController::class, 'index'])->menu('settings');
