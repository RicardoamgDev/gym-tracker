<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ExerciseController;
use App\Http\Controllers\Api\MuscleGroupController;
use App\Http\Controllers\Api\ProgramController;
use App\Http\Controllers\Api\StatsController;
use App\Http\Controllers\Api\WorkoutController;
use Illuminate\Support\Facades\Route;

// Públicas
// Límite de intentos por IP: frena fuerza bruta sobre contraseñas.
Route::middleware('throttle:10,1')->group(function () {
    Route::post('register', [AuthController::class, 'register']);
    Route::post('login', [AuthController::class, 'login']);
});

// Protegidas con Sanctum
Route::middleware('auth:sanctum')->group(function () {
    Route::get('me', [AuthController::class, 'me']);
    Route::post('logout', [AuthController::class, 'logout']);

    Route::get('muscle-groups', [MuscleGroupController::class, 'index']);
    Route::post('muscle-groups', [MuscleGroupController::class, 'store']);

    Route::get('exercises', [ExerciseController::class, 'index']);
    Route::post('exercises', [ExerciseController::class, 'store']);
    Route::get('exercises/{exercise}/history', [ExerciseController::class, 'history']);
    Route::delete('exercises/{exercise}', [ExerciseController::class, 'destroy']);

    Route::apiResource('workouts', WorkoutController::class);

    Route::prefix('stats')->group(function () {
        Route::get('progression', [StatsController::class, 'progression']);
        Route::get('weekly-volume', [StatsController::class, 'weeklyVolume']);
        Route::get('muscle-distribution', [StatsController::class, 'muscleDistribution']);
        Route::get('calendar', [StatsController::class, 'calendar']);
    });

    // Periodización (módulo opcional: sin plan activo nada de lo anterior cambia)
    Route::get('program', [ProgramController::class, 'show']);
    Route::post('program', [ProgramController::class, 'store']);
    Route::get('program/today', [ProgramController::class, 'today']);
    Route::get('program/weeks/{week}', [ProgramController::class, 'week'])->whereNumber('week');
});
