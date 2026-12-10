<?php

use App\Http\Controllers\MemberProfileController;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request): RedirectResponse {
    if ($request->user() !== null) {
        return redirect()->route('member.profile.show');
    }

    return redirect()->route('login');
})->name('home');

Route::middleware('auth')->group(function (): void {
    Route::get('/profile', [MemberProfileController::class, 'show'])
        ->name('member.profile.show');
    Route::patch('/profile', [MemberProfileController::class, 'update'])
        ->name('member.profile.update');
});
