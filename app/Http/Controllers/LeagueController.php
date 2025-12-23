<?php

namespace App\Http\Controllers;

use App\Http\Requests\DrawGroup\DrawGroupRequest;
use App\Http\Resources\ErrorJsonResource;
use App\Http\Resources\SuccessJsonResource;
use App\Models\Group;
use App\Models\GroupTeamPoint;
use App\Models\League;
use App\Models\Team;
use App\Services\DrawGroupsService;
use App\Services\FixtureService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

class LeagueController extends Controller
{
    public function detail()
    {
        $data = League::first();

        return new SuccessJsonResource($data);
    }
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

    public function getGroups($league_id)
    {
        $league = League::find($league_id);

        if (!$league) {
            return new ErrorJsonResource('League not found', 404);
        }

        $groups = Group::query()
            ->where('league_id', $league->id)
            ->orderBy('id')
            ->get(['id', 'name']);

        $groupIds = $groups->pluck('id')->all();

        // Tüm puanları tek seferde çek (N+1 olmasın)
        $points = GroupTeamPoint::query()
            ->whereIn('group_id', $groupIds)
            ->orderByDesc('points')
            ->orderByDesc('avarage')
            ->get([
                'group_id',
                'team_id',
                'win',
                'draw',
                'loss',
                'avarage',
                'points',
            ]);

        // Takım bilgileri
        $teamIds = $points->pluck('team_id')->unique()->values()->all();
        $teams = Team::query()
            ->whereIn('id', $teamIds)
            ->get(['id', 'name'])
            ->keyBy('id');

        // group_id -> standings[]
        $standingsByGroup = $points
            ->groupBy('group_id')
            ->map(function ($rows) use ($teams) {
                return $rows->values()->map(function ($row, $idx) use ($teams) {
                    $team = $teams[$row->team_id] ?? null;

                    return [
                        'position' => $idx + 1,
                        'team' => [
                            'id' => (int) $row->team_id,
                            'name' => $team?->name ?? null,
                        ],
                        'win' => (int) $row->win,
                        'loss' => (int) $row->loss,
                        'draw' => (int) $row->draw,
                        'avarage' => (int) $row->avarage,
                        'points' => (int) $row->points,
                    ];
                })->all();
            });

        $data = $groups->map(function ($g) use ($standingsByGroup) {
            return [
                'group_id' => (int) $g->id,
                'group_name' => $g->name,
                'standings' => $standingsByGroup[$g->id] ?? [],
            ];
        })->all();

        return new SuccessJsonResource([
            'league_id' => (int) $league->id,
            'groups' => $data,
        ]);
    }

    public function resetLeague()
    {
        Artisan::call('db-reset');
        Artisan::call('cache:clear');

        return new SuccessJsonResource('League has been reset successfully.',);
    }
}
