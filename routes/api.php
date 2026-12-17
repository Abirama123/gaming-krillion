<?php

use App\Http\Controllers\Api\GameTriviaController;
use Illuminate\Support\Facades\Route;

Route::get('/daily-prompts', [GameTriviaController::class, 'dailyPrompts']);
Route::get('/games/search', [GameTriviaController::class, 'searchGames']);
Route::post('/submit-answer', [GameTriviaController::class, 'submitAnswer']);
