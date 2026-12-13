<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\PortraitController;
use App\Http\Controllers\Workspaces\WorkspaceController;
use App\Http\Controllers\Workspaces\WorkspaceInvitationController;
use App\Http\Controllers\Workspaces\WorkspaceMemberController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

// Invitation links from e-mails (signed in or not).
Route::middleware('throttle:30,1')->group(function () {
    Route::get('invitations/{token}', [InvitationController::class, 'show'])->name('invitations.show');
    Route::post('invitations/{token}/register', [InvitationController::class, 'register'])
        ->middleware(['guest', 'throttle:6,1'])
        ->name('invitations.register');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::post('invitations/{token}/accept', [InvitationController::class, 'accept'])
        ->middleware('throttle:6,1')
        ->name('invitations.accept');

    Route::middleware('two-factor.required')->group(function () {
        Route::get('dashboard', DashboardController::class)->name('dashboard');

        // Global parliament data (not workspace-scoped).
        Route::get('portraits/{person}', PortraitController::class)->name('portraits.show');

        Route::get('workspaces', [WorkspaceController::class, 'index'])->name('workspaces.index');
        Route::post('workspaces', [WorkspaceController::class, 'store'])->name('workspaces.store');

        // Everything inside a workspace. Non-members get 404 (ResolveWorkspace);
        // child models must belong to the workspace (scopeBindings).
        Route::prefix('w/{workspace}')
            ->middleware('workspace')
            ->scopeBindings()
            ->name('workspaces.')
            ->group(function () {
                Route::get('/', [WorkspaceController::class, 'show'])->name('show');
                Route::get('settings', [WorkspaceController::class, 'edit'])->name('edit');
                Route::patch('settings', [WorkspaceController::class, 'update'])->name('update');

                Route::get('members', [WorkspaceMemberController::class, 'index'])->name('members.index');
                Route::patch('members/{member}', [WorkspaceMemberController::class, 'update'])->name('members.update');
                Route::delete('members/{member}', [WorkspaceMemberController::class, 'destroy'])->name('members.destroy');

                Route::post('invitations', [WorkspaceInvitationController::class, 'store'])->name('invitations.store');
                Route::delete('invitations/{invitation}', [WorkspaceInvitationController::class, 'destroy'])->name('invitations.destroy');
            });
    });
});

require __DIR__.'/settings.php';
