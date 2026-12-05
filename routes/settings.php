<?php

use App\Http\Controllers\Settings\FactoryPermissionsController;
use App\Http\Controllers\Settings\OllamaModelController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/Appearance')->name('appearance.edit');
});

Route::middleware(['auth', 'verified'])->prefix('settings/ollama')->name('ollama.')->group(function () {
    Route::get('models', [OllamaModelController::class, 'catalog'])->middleware('throttle:30,1')->name('catalog');
    Route::patch('preference', [OllamaModelController::class, 'preference'])->middleware('throttle:15,1')->name('preference');

    Route::middleware('can:manage-ollama')->group(function () {
        Route::get('/', [OllamaModelController::class, 'edit'])->name('edit');
        Route::patch('/', [OllamaModelController::class, 'update'])->middleware('throttle:15,1')->name('update');
        Route::post('import', [OllamaModelController::class, 'import'])->middleware('throttle:4,1')->name('import');
    });
});

Route::middleware(['auth', 'verified', 'can:manage-factory-permissions'])->prefix('settings/permissions')->name('permissions.')->group(function () {
    Route::get('/', [FactoryPermissionsController::class, 'index'])->name('index');
    Route::patch('users/{user}', [FactoryPermissionsController::class, 'updateUser'])->name('users.update');
    Route::patch('departments/{department}', [FactoryPermissionsController::class, 'updateDepartment'])->name('departments.update');
});
