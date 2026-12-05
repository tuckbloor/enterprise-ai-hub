<?php

use App\Http\Controllers\DepartmentQuestionController;
use App\Http\Controllers\FactoryAgentController;
use App\Http\Controllers\JobInvestigationController;
use App\Http\Controllers\PurchasingQuestionController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [FactoryAgentController::class, 'index'])->name('dashboard');
    Route::get('investigate', [JobInvestigationController::class, 'show'])->name('investigation.show');
    Route::post('investigate/questions', JobInvestigationController::class)->middleware('throttle:10,1')->name('investigation.questions.store');
    Route::post('agents/purchasing/questions', PurchasingQuestionController::class)
        ->middleware('throttle:10,1')
        ->name('purchasing.questions.store');
    Route::post('agents/{agent}/questions', DepartmentQuestionController::class)
        ->whereIn('agent', ['hr', 'it', 'documents'])
        ->middleware('throttle:10,1')
        ->name('departments.questions.store');
    Route::get('agents/{agent}', [FactoryAgentController::class, 'show'])->name('agents.show');
});

require __DIR__.'/settings.php';
