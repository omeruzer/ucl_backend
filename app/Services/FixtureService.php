<?php

namespace App\Services;

use App\Models\League;
use App\Models\Group;
use App\Models\GroupTeam;
use App\Models\Fixture;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class FixtureService
{
    public function generateGroupStage(int $leagueId): array
    {
        return DB::transaction(function () use ($leagueId) {
            $league = League::query()->findOrFail($leagueId);

            $groups = Group::query()
                ->where('league_id', $league->id)
                ->orderBy('id')
                ->get();

            if ($groups->count() !== 8) {
                throw new RuntimeException("League must have exactly 8 groups.");
            }

            $groupIds = $groups->pluck('id')->all();

            $groupTeams = GroupTeam::query()
                ->whereIn('group_id', $groupIds)
                ->orderBy('id')
                ->get()
                ->groupBy('group_id');

            foreach ($groups as $group) {
                $teamCount = ($groupTeams[$group->id] ?? collect())->count();
                if ($teamCount !== 4) {
                    throw new RuntimeException("{$group->name} must have exactly 4 teams. Found: {$teamCount}");
                }
            }

            Fixture::query()
                ->where('league_id', $league->id)
                ->where('stage', 'group')
                ->delete();

            $startTuesday = $this->nextTuesday(Carbon::now('Europe/Istanbul'))->setTime(20, 45);

            $rows = [];

            foreach ($groups as $group) {
                $teamIds = ($groupTeams[$group->id] ?? collect())
                    ->pluck('team_id')
                    ->values()
                    ->all();

                $rounds = $this->generate4TeamDoubleRoundRobin($teamIds);

                for ($week = 1; $week <= 6; $week++) {
                    $pairings = $rounds[$week];

                    $tuesday = (clone $startTuesday)->addWeeks($week - 1);
                    $wednesday = (clone $tuesday)->addDay();

                    $rows[] = [
                        'league_id'    => $league->id,
                        'group_id'     => $group->id,
                        'stage'        => 'group',
                        'week'         => $week,
                        'match_date'   => $tuesday->toDateTimeString(),
                        'home_team_id' => $pairings[0]['home'],
                        'away_team_id' => $pairings[0]['away'],
                        'created_at'   => now(),
                        'updated_at'   => now(),
                    ];

                    $rows[] = [
                        'league_id'    => $league->id,
                        'group_id'     => $group->id,
                        'stage'        => 'group',
                        'week'         => $week,
                        'match_date'   => $wednesday->toDateTimeString(),
                        'home_team_id' => $pairings[1]['home'],
                        'away_team_id' => $pairings[1]['away'],
                        'created_at'   => now(),
                        'updated_at'   => now(),
                    ];
                }
            }

            Fixture::query()->insert($rows);

            return [
                'league_id' => $league->id,
                'groups' => 8,
                'weeks' => 6,
                'fixtures_per_group' => 12,
                'total_fixtures' => count($rows),
                'start_matchday' => $startTuesday->toDateString(),
            ];
        });
    }

    private function generate4TeamDoubleRoundRobin(array $t): array
    {
        if (count($t) !== 4) {
            throw new RuntimeException("Expected exactly 4 teams to generate group schedule.");
        }

        $r1 = [
            ['home' => $t[0], 'away' => $t[3]],
            ['home' => $t[1], 'away' => $t[2]],
        ];
        $r2 = [
            ['home' => $t[0], 'away' => $t[2]],
            ['home' => $t[3], 'away' => $t[1]],
        ];
        $r3 = [
            ['home' => $t[0], 'away' => $t[1]],
            ['home' => $t[2], 'away' => $t[3]],
        ];

        $r4 = $this->reverseRound($r1);
        $r5 = $this->reverseRound($r2);
        $r6 = $this->reverseRound($r3);

        return [
            1 => $r1,
            2 => $r2,
            3 => $r3,
            4 => $r4,
            5 => $r5,
            6 => $r6,
        ];
    }

    private function reverseRound(array $round): array
    {
        return array_map(function (array $m) {
            return ['home' => $m['away'], 'away' => $m['home']];
        }, $round);
    }

    private function nextTuesday(Carbon $now): Carbon
    {
        return (clone $now)->next(Carbon::TUESDAY);
    }
}
