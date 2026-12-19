<?php

use App\Http\Controllers\Access\GroupController;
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

require __DIR__.'/settings.php';
