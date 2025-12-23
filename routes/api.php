<?php

use App\Http\Controllers\LeagueDrawController;
use App\Http\Controllers\LeaguePlayController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

// routes/api.php

Route::group(['prefix' => 'league'], function () {
    Route::post('/draw-groups-and-fixture', [LeagueDrawController::class, 'drawGroupsAndFixture']);
});
Route::group(['prefix' => 'play'], function () {
    Route::post('/group-week-matches', [LeaguePlayController::class, 'playNextGroupWeek']);
});
