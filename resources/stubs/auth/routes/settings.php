<?php

declare(strict_types=1);

use {{namespace}}Http\Controllers\Settings\AppearanceController;
use {{namespace}}Http\Controllers\Settings\PasswordController;
use {{namespace}}Http\Controllers\Settings\ProfileController;
use {{namespace}}Http\Controllers\Settings\SecurityController;
use Illuminate\Support\Facades\Route;

/*
 * Keyring's own routes change the email address, password and sign-in methods.
 * Put keyring.fresh:15m on other sensitive changes, and keyring.owner:15m on
 * routes that only end access.
 */
Route::prefix('settings')->group(function (): void {
    Route::get('profile', [ProfileController::class, 'edit'])->middleware('auth')->name('settings.profile.edit');
    Route::patch('profile', [ProfileController::class, 'update'])->middleware('auth')->name('settings.profile.update');
    Route::delete('profile', [ProfileController::class, 'destroy'])->middleware(['auth', 'keyring.fresh:15m'])->name('settings.profile.destroy');

    Route::get('security', [SecurityController::class, 'edit'])->middleware(['auth', 'verified'])->name('settings.security.edit');
    Route::get('password', [PasswordController::class, 'edit'])->middleware('auth')->name('settings.password.edit');

    Route::get('appearance', [AppearanceController::class, 'edit'])->middleware('auth')->name('settings.appearance.edit');
});
