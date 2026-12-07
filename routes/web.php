<?php

use App\Http\Controllers\DownloadBackupController;
use App\Http\Controllers\DownloadDataExportController;
use App\Http\Controllers\HelpCaptureController;
use App\Http\Controllers\UploadBackupController;
use Illuminate\Support\Facades\Route;

// No public page: everything redirects to the panel, which requires login and MFA.
Route::redirect('/', '/app');

// Full export: signed link, single use, owner only.
Route::get('/exports/{export}', DownloadDataExportController::class)
    ->middleware(['auth', 'signed'])
    ->name('exports.download');

// Backup archive: signed link, owner only.
Route::get('/backups/{archive}', DownloadBackupController::class)
    ->middleware(['auth', 'signed'])
    ->name('backups.download');

// Backup archive sent from the owner's computer, in chunks.
Route::post('/backups/upload', UploadBackupController::class)
    ->middleware('auth')
    ->name('backups.upload');

// User guide screenshots: full accounts only, names on a whitelist.
Route::get('/aide/captures/{name}', HelpCaptureController::class)
    ->middleware('auth')
    ->name('help.capture');

Route::fallback(fn () => redirect()->route('filament.app.auth.login'));
