<?php

use App\Http\Controllers\LeagueDrawController;
use App\Http\Controllers\LeaguePlayController;
use App\Http\Controllers\PlayOffController;
use Illuminate\Support\Facades\Route;

Route::group(['prefix' => 'league'], function () {
    Route::post('/draw-groups-and-fixture', [LeagueDrawController::class, 'drawGroupsAndFixture']);
    Route::get('/get-groups/{league_id}', [LeagueDrawController::class, 'getGroups']);
});

Route::group(['prefix' => 'play'], function () {
    Route::post('/group-week-matches', [LeaguePlayController::class, 'playNextGroupWeek']);
});

Route::prefix('/playoffs')->group(function () {

    Route::prefix('/r16')->group(function () {
        Route::post('/create', [PlayOffController::class, 'createR16']);
        Route::post('/play-next-leg', [PlayOffController::class, 'playR16NextLeg']);
        Route::get('/matches/{league_id}', [PlayOffController::class, 'getR16Matches']);
    });

    Route::prefix('/qf')->group(function () {
        Route::post('/create', [PlayOffController::class, 'createQF']);
        Route::post('/play-next-leg', [PlayOffController::class, 'playQFNextLeg']);
        Route::get('/matches/{league_id}', [PlayOffController::class, 'getQFMatches']);
    });

    Route::prefix('/sf')->group(function () {
        Route::post('/create', [PlayOffController::class, 'createSF']);
        Route::post('/play-next-leg', [PlayOffController::class, 'playSFNextLeg']);
        Route::get('/matches/{league_id}', [PlayOffController::class, 'getSFMatches']);
    });

    Route::prefix('/final')->group(function () {
        Route::post('/create', [PlayOffController::class, 'createFinal']);
        Route::post('/play', [PlayOffController::class, 'playFinal']);
        Route::get('/match/{league_id}', [PlayOffController::class, 'getFinalMatch']);
    });
});

Route::get('/get-champion/{league_id}', [PlayOffController::class, 'getChampion']);
