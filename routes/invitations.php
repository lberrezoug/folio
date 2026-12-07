<?php

use App\Http\Controllers\InvitationController;
use Illuminate\Support\Facades\Route;

// Only public page of Folio besides login: accepting an invitation.
// Signed link (48 h expiry) + hashed token in the database, single use, 10 attempts per minute.
Route::middleware(['throttle:10,1', 'signed'])->group(function () {
    Route::get('/invitations/{token}', [InvitationController::class, 'show'])->name('invitations.show');
    Route::post('/invitations/{token}', [InvitationController::class, 'accept'])->name('invitations.accept');
});
