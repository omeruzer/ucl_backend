<?php

namespace App\Http\Controllers;

use App\Http\Resources\ErrorJsonResource;
use App\Http\Resources\SuccessJsonResource;
use App\Models\League;
use App\Services\DrawGroupsService;
use Illuminate\Http\Request;

class LeagueDrawController extends Controller
{
    public function drawGroups($id)
    {
        $league = League::find($id);

        if (!$league) {
            return new ErrorJsonResource('League not found', 404);
        }

        $service = new DrawGroupsService();
        $result = $service->draw($league->id);

        return new SuccessJsonResource($result);
    }
}
