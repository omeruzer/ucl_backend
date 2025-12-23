<?php

namespace App\Http\Controllers;

use App\Http\Resources\SuccessJsonResource;
use App\Models\Team;
use GrahamCampbell\ResultType\Success;
use Illuminate\Http\Request;

class TeamController extends Controller
{
    public function all(Request $request)
    {
        $teams = Team::all();

        return new SuccessJsonResource($teams);
    }


    public function pot(Request $request)
    {
        $teams = Team::query()
            ->select(['id', 'name', 'pot', 'power']) // power varsa kalsın, yoksa kaldır
            ->orderBy('pot')
            ->orderByDesc('power')
            ->orderBy('name')
            ->get();

        $pots = $teams
            ->groupBy('pot')
            ->map(function ($rows, $potNo) {
                return [
                    'pot' => (int) $potNo,
                    'teams' => $rows->values()->map(function ($t) {
                        return [
                            'id' => (int) $t->id,
                            'name' => $t->name,
                            'pot' => (int) $t->pot,
                            'power' => isset($t->power) ? (int) $t->power : null,
                        ];
                    })->all(),
                ];
            })
            ->values()
            ->all();

        return new SuccessJsonResource([
            'pots' => $pots,
        ]);
    }

    public function teamFixture($team_id)
    {
        $team = Team::find($team_id);

        if (!$team) {
            return response()->json([
                'success' => false,
                'message' => 'Team not found',
            ], 404);
        }

        $fixtures = $team->fixtures()
            ->with([
                'homeTeam:id,name,pot,power',
                'awayTeam:id,name,pot,power',
                'score:fixture_id,home_team_score,away_team_score',
            ])
            ->orderBy('match_date')->get();

        return new SuccessJsonResource(($fixtures));
    }
}
