<?php

use App\Http\Controllers\BrandLogoController;
use Illuminate\Support\Facades\Route;

// Panel logo, public (login page): see BrandLogoController.
// No session or cookie: no `web` group, only SecurityHeaders (global) applies.
// Rate limited: the route is public and an SVG logo is sanitized before being served.
Route::get('/brand/logo', BrandLogoController::class)->middleware('throttle:120,1')->name('brand.logo');
Route::get('/brand/logo-dark', BrandLogoController::class)->defaults('asset', 'logo-dark')->middleware('throttle:120,1')->name('brand.logo-dark');
Route::get('/brand/favicon', BrandLogoController::class)->defaults('asset', 'favicon')->middleware('throttle:120,1')->name('brand.favicon');
