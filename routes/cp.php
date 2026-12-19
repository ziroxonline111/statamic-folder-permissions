<?php

use Illuminate\Support\Facades\Route;
use KareliaLabs\FolderPermissions\Http\Controllers\OverviewController;

Route::prefix('folder-permissions')->name('karelia-folder-permissions.')->group(function () {
    Route::get('/', [OverviewController::class, 'index'])->name('index');
    Route::post('check', [OverviewController::class, 'check'])->name('check');
});
