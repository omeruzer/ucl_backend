<?php

namespace App\Http\Controllers;

use App\Http\Requests\PlayMatch\PlayGroupWeekRequest;
use App\Http\Resources\ErrorJsonResource;
use App\Http\Resources\SuccessJsonResource;
use App\Models\League;
use App\Services\ScoreService;
use Illuminate\Http\Request;

class LeaguePlayController extends Controller
{
    public function playNextGroupWeek(PlayGroupWeekRequest $request)
    {
        $league = League::find($request->league_id);

        if (!$league) {
            return new ErrorJsonResource('League not found', 404);
        }

        $scoreService = new ScoreService();
        $result = $scoreService->playNextGroupWeek($league->id);

        return new SuccessJsonResource($result);
    }
}
