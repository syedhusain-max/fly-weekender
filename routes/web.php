<?php

use App\Http\Controllers\HealthController;
use App\Http\Controllers\OutboundRedirectController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\TelemetryController;
use App\Http\Controllers\TripSearchController;
use App\Http\Middleware\TelemetryAccessMiddleware;
use Illuminate\Support\Facades\Route;

Route::get('/', [TripSearchController::class, 'index'])
    ->middleware('throttle:travel-search')
    ->name('home');

Route::get('/weekend-from/{origin}/{passport}', [TripSearchController::class, 'landing'])
    ->middleware('throttle:travel-search')
    ->name('landing.route');

Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');

Route::get('/go', OutboundRedirectController::class)
    ->middleware(['signed', 'throttle:outbound-click'])
    ->name('outbound.redirect');

Route::get('/telemetry', [TelemetryController::class, 'index'])
    ->middleware(TelemetryAccessMiddleware::class)
    ->name('telemetry');

Route::get('/health', HealthController::class)->name('health');

Route::view('/disclosure', 'travel.disclosure')->name('disclosure');
