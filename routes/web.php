<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AdminReportController;
Route::get('/', function () {
    return view('welcome');
});
Route::get('/', function () {
    return view('game');
});
Route::prefix('admin/reports')->name('admin.reports.')->group(function () {
    Route::get('/', [AdminReportController::class, 'index'])->name('index');
    Route::post('/run-ai', [AdminReportController::class, 'runAiCheck'])->name('run-ai');
    Route::post('/{id}/approve', [AdminReportController::class, 'approve'])->name('approve');
    Route::post('/{id}/reject', [AdminReportController::class, 'reject'])->name('reject');
});