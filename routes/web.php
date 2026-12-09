<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ChapterController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PageImageController;
use App\Http\Controllers\PageZipImportController;
use App\Http\Controllers\WorkController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/connexion', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/connexion', [AuthController::class, 'login']);
});

Route::middleware('auth')->group(function () {
    Route::post('/deconnexion', [AuthController::class, 'logout'])->name('logout');

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    Route::resource('works', WorkController::class)->except(['index']);

    Route::resource('works.chapters', ChapterController::class)
        ->except(['index', 'show']);

    // Pages d'un chapitre (Phase 2).
    Route::scopeBindings()
        ->prefix('works/{work}/chapters/{chapter}/pages')
        ->name('works.chapters.pages.')
        ->group(function () {
            Route::get('/', [PageController::class, 'index'])->name('index');
            Route::post('/', [PageController::class, 'store'])->name('store');
            Route::post('zip', PageZipImportController::class)->name('zip');
            Route::put('order', [PageController::class, 'reorder'])->name('reorder');
            Route::delete('{page}', [PageController::class, 'destroy'])->name('destroy');
            Route::get('{page}/image', [PageImageController::class, 'image'])->name('image');
            Route::get('{page}/thumbnail', [PageImageController::class, 'thumbnail'])->name('thumbnail');
        });
});