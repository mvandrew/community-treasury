<?php

use App\Http\Controllers\Access\CommunityController;
use App\Http\Controllers\Access\GroupController;
use App\Http\Controllers\Access\UserController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::get('dashboard', DashboardController::class)->middleware('auth')->name('dashboard');

Route::middleware(['auth', 'can:manage-access'])
    ->prefix('access/groups')->name('access.groups.')->group(function () {
        Route::get('/', [GroupController::class, 'index'])->name('index');
        Route::get('/create', [GroupController::class, 'create'])->name('create');
        Route::post('/', [GroupController::class, 'store'])->name('store');
        Route::get('/{group}/edit', [GroupController::class, 'edit'])->whereNumber('group')->name('edit');
        Route::patch('/{group}', [GroupController::class, 'update'])->whereNumber('group')->name('update');
    });

Route::middleware(['auth', 'can:manage-access'])
    ->prefix('access/users')->name('access.users.')->group(function () {
        Route::get('/', [UserController::class, 'index'])->name('index');
        Route::get('/create', [UserController::class, 'create'])->name('create');
        Route::post('/', [UserController::class, 'store'])->name('store');
        Route::put('/{user}/password', [UserController::class, 'password'])->whereNumber('user')->name('password');
        Route::get('/{user}/edit', [UserController::class, 'edit'])->whereNumber('user')->name('edit');
        Route::patch('/{user}', [UserController::class, 'update'])->whereNumber('user')->name('update');
    });

Route::middleware(['auth', 'can:manage-access'])->group(function () {
    Route::get('access/community', [CommunityController::class, 'edit'])->name('community.edit');
    Route::patch('access/community', [CommunityController::class, 'update'])->name('community.update');
});

require __DIR__.'/settings.php';
