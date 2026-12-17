<?php

use App\Http\Controllers\Api\AnswerReportController;
use App\Http\Controllers\Api\GameTriviaController;
use Illuminate\Support\Facades\Route;

Route::get('/daily-prompts', [GameTriviaController::class, 'dailyPrompts']);
Route::get('/games/search', [GameTriviaController::class, 'searchGames']);
Route::post('/submit-answer', [GameTriviaController::class, 'submitAnswer']);

// Endpoint laporan "Jawabanku Harusnya Benar"
Route::post('/report-answer', [AnswerReportController::class, 'store']);
Route::get('/admin/reports', [AnswerReportController::class, 'index']);
Route::post('/admin/reports/{id}/approve', [AnswerReportController::class, 'approve']);
