<?php

namespace App\Http\Controllers;

use App\Http\Requests\DrawGroup\DrawGroupRequest;
use App\Http\Resources\ErrorJsonResource;
use App\Http\Resources\SuccessJsonResource;
use App\Models\League;
use App\Services\DrawGroupsService;
use App\Services\FixtureService;
use Illuminate\Http\Request;

class LeagueDrawController extends Controller
{
    public function drawGroupsAndFixture(DrawGroupRequest $request)
    {
        $league = League::find($request->league_id);

        if (!$league) {
            return new ErrorJsonResource('League not found', 404);
        }

        $drawGroupService = new DrawGroupsService();
        $drawGroupResult = $drawGroupService->draw($league->id);

        $fixtureService = new FixtureService();
        $fixtureResult = $fixtureService->generateGroupStage($league->id);

        $data = ['groups' => $drawGroupResult, 'fixtures' => $fixtureResult];

        return new SuccessJsonResource($data);
    }
}
