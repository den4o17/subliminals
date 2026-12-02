<?php

use App\Http\Controllers\GeneratorController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\SeoController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PageController::class, 'home'])->name('home');
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('robots');
Route::view('/privacy', 'pages.legal.privacy')->name('privacy');
Route::view('/consent', 'pages.legal.consent')->name('consent');

Route::get('/generator', [GeneratorController::class, 'index'])->name('generator');
Route::post('/generator', [GeneratorController::class, 'store'])->middleware('throttle:10,1')->name('generator.store');
Route::post('/lead', [GeneratorController::class, 'lead'])->middleware('throttle:10,1')->name('lead.store');

// Результат генерации. Токен в адресе - единственная защита, поэтому он длинный и случайный.
Route::prefix('/t/{generation}')->where(['generation' => '[A-Za-z0-9]{40}'])->group(function () {
    Route::get('/', [GeneratorController::class, 'show'])->name('generation.show');
    Route::get('/status', [GeneratorController::class, 'status'])->name('generation.status');
    Route::get('/download', [GeneratorController::class, 'download'])->name('generation.download');
    Route::post('/paywall', [GeneratorController::class, 'paywall'])->name('generation.paywall');
});
Route::get('/download/{slug}/{number}', [PageController::class, 'download'])
    ->where(['slug' => '[a-z0-9-]+', 'number' => '[1-9]\d?'])
    ->name('download');

// Темы и справочные статьи - последним роутом, чтобы не перехватывать остальные адреса.
Route::get('/{slug}', [PageController::class, 'show'])
    ->where('slug', '[a-z0-9-]+')
    ->name('topic');
