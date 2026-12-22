<?php

declare(strict_types=1);

use App\Http\Controllers\Site\DemoController;
use App\Http\Controllers\Site\SiteController;
use Illuminate\Support\Facades\Route;

// Sprint 10: providers' public websites, on each provider's own address. No sessions or cookies: nothing to track.
// LP-1a (fixed 22 Dec 2026): Apply and Book a Demo use their own limits (site-apply, site-demo: AppServiceProvider).
Route::middleware(['tenant:optional', 'throttle:120,1'])->group(function (): void {
    Route::get('/', [SiteController::class, 'home'])->name('site.home');
    Route::get('/programmes/{slug}', [SiteController::class, 'programme'])->where('slug', '[a-z0-9-]+')->name('site.programme');
    Route::get('/openings', [SiteController::class, 'openings'])->name('site.openings'); // OB-7
    Route::get('/employers', [SiteController::class, 'page'])->name('site.employers'); // WT-3
    Route::get('/about', [SiteController::class, 'page'])->name('site.about');
    Route::get('/centres/{slug}', [SiteController::class, 'centre'])->where('slug', '[a-z0-9-]+')->name('site.centre'); // WT-4
    Route::get('/openings/{slug}', [SiteController::class, 'opening'])->where('slug', '[a-z0-9-]+')->name('site.opening');
    Route::get('/apply', [SiteController::class, 'apply'])->name('site.apply');
    Route::get('/apply/{slug}', [SiteController::class, 'apply'])->where('slug', '[a-z0-9-]+')->name('site.apply.programme');
    Route::post('/apply/id', [SiteController::class, 'scan'])->middleware('throttle:site-apply')->name('site.scan'); // U7-3a
    Route::post('/apply', [SiteController::class, 'submit'])->middleware('throttle:site-apply')->name('site.submit');
    Route::post('/demo', [DemoController::class, 'store'])->middleware('throttle:site-demo')->name('site.demo'); // OB-1: the platform's "Book a demo"
    // LP-1a: the platform website's pages (on the bare domain; 404 on an academy's site).
    Route::get('/training-providers', [SiteController::class, 'platform'])->name('site.platform.providers');
    Route::get('/quality-bodies', [SiteController::class, 'platform'])->name('site.platform.quality');
    Route::get('/learners', [SiteController::class, 'platform'])->name('site.platform.learners');
    Route::get('/pricing', [SiteController::class, 'platform'])->name('site.platform.pricing');
    Route::get('/site-visit-check', [SiteController::class, 'platform'])->name('site.platform.check'); // LP-1b
    Route::get('/your-numbers', [SiteController::class, 'platform'])->name('site.platform.numbers');
    Route::get('/guides', [SiteController::class, 'platform'])->name('site.platform.guides'); // LP-1c
    Route::get('/guides/{slug}', [SiteController::class, 'guide'])->where('slug', '[a-z0-9-]+')->name('site.platform.guide');
    Route::get('/quality-bodies/summary', [SiteController::class, 'platform'])->name('site.platform.summary');
    Route::get('/ask', [SiteController::class, 'ask'])->name('site.platform.ask'); // LP-2
    Route::post('/ask', [SiteController::class, 'ask'])->middleware('throttle:ask')->name('site.platform.ask.send');
    Route::get('/terms', [SiteController::class, 'legal'])->name('site.terms'); // OB-5b
    Route::get('/privacy', [SiteController::class, 'legal'])->name('site.privacy');
    Route::get('/sitemap.xml', [SiteController::class, 'sitemap'])->name('site.sitemap');
    Route::get('/robots.txt', [SiteController::class, 'robots'])->name('site.robots');
});
