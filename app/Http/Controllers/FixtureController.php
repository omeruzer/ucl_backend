<?php

namespace App\Http\Controllers;

use App\Http\Resources\ErrorJsonResource;
use App\Http\Resources\SuccessJsonResource;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Group;
use Illuminate\Http\Request;

class FixtureController extends Controller
{

    /**
     * Tek grup – belirli hafta
     * POST /fixture/group/{group_id}/week/{week}
     * body: { league_id }
     */
    public function getGroupWeekFixtures(int $group_id, int $week, int $league_id)
    {
        $leagueId = (int) $league_id;

        $league = League::find($leagueId);
        if (!$league) {
            return new ErrorJsonResource('League not found', 404);
        }

        $group = Group::where('league_id', $leagueId)
            ->where('id', $group_id)
            ->first();

        if (!$group) {
            return new ErrorJsonResource('Group not found for this league', 404);
        }

        $fixtures = Fixture::query()
            ->where('league_id', $leagueId)
            ->where('stage', 'group')
            ->where('group_id', $group_id)
            ->where('week', $week)
            ->with([
                'score:fixture_id,home_team_score,away_team_score',
                'homeTeam:id,name',
                'awayTeam:id,name',
                'group:id,name',
            ])
            ->orderBy('match_date')
            ->get();

        return new SuccessJsonResource([
            'league_id' => $leagueId,
            'week' => $week,
            'group_id' => $group_id,
            'group_name' => $group->name,
            'matches' => $this->mapFixtures($fixtures),
        ]);
    }

    /**
     * Ortak mapping (DRY)
     */
    private function mapFixtures($fixtures): array
    {
        return $fixtures->map(function ($fx) {
            return [
                'fixture_id' => (int) $fx->id,
                'week' => (int) $fx->week,
                'date' => $fx->match_date,
                'group' => [
                    'id' => (int) $fx->group_id,
                    'name' => $fx->group?->name,
                ],
                'home' => [
                    'id' => (int) $fx->home_team_id,
                    'name' => $fx->homeTeam?->name,
                    'score' => $fx->score?->home_team_score,
                ],
                'away' => [
                    'id' => (int) $fx->away_team_id,
                    'name' => $fx->awayTeam?->name,
                    'score' => $fx->score?->away_team_score,
                ],
                'played' => (bool) $fx->score,
            ];
        })->values()->all();
    }
}
