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
    /**
     * Group Stage Fixture Rules:
     * - 8 group, each has 4 teams
     * - double round-robin (each pair plays twice: 1 home + 1 away)
     * - each team plays 6 matches total (3 home, 3 away)
     * - 6 weeks, each week 2 matches per group
     * - matchdays: Tuesday & Wednesday
     *
     * Generates fixtures for ALL groups in a league.
     */
    public function generateGroupStage(int $leagueId): array
    {
        return DB::transaction(function () use ($leagueId) {
            $league = League::query()->findOrFail($leagueId);

            // 1) Load 8 groups
            $groups = Group::query()
                ->where('league_id', $league->id)
                ->orderBy('id')
                ->get();

            if ($groups->count() !== 8) {
                throw new RuntimeException("League must have exactly 8 groups.");
            }

            // 2) Ensure each group has exactly 4 teams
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

            // 3) Clear existing group fixtures (Eloquent)
            Fixture::query()
                ->where('league_id', $league->id)
                ->where('stage', 'group')
                ->delete();

            // 4) Start date: next Tuesday 20:45 (Istanbul)
            $startTuesday = $this->nextTuesday(Carbon::now('Europe/Istanbul'))->setTime(20, 45);

            // 5) Build insert rows
            $rows = [];

            foreach ($groups as $group) {
                $teamIds = ($groupTeams[$group->id] ?? collect())
                    ->pluck('team_id')
                    ->values()
                    ->all();

                // IMPORTANT: This algorithm is NOT random. It guarantees:
                // each team plays others 1 home + 1 away
                // total 6 matches (3 home, 3 away)
                $rounds = $this->generate4TeamDoubleRoundRobin($teamIds);

                // 6 weeks
                for ($week = 1; $week <= 6; $week++) {
                    $pairings = $rounds[$week]; // always 2 matches

                    $tuesday = (clone $startTuesday)->addWeeks($week - 1);
                    $wednesday = (clone $tuesday)->addDay();

                    // Match 1 on Tuesday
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

                    // Match 2 on Wednesday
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

            // 6) Insert all fixtures at once
            Fixture::query()->insert($rows);

            // optional league status update
            // $league->status = 'group_fixture_generated';
            // $league->save();

            return [
                'league_id' => $league->id,
                'groups' => 8,
                'weeks' => 6,
                'fixtures_per_group' => 12, // 6 weeks * 2 matches
                'total_fixtures' => count($rows), // 96
                'start_matchday' => $startTuesday->toDateString(),
            ];
        });
    }

    /**
     * Deterministic 4-team double round-robin schedule.
     *
     * For teams [t0, t1, t2, t3]:
     * Round 1: t0 vs t3, t1 vs t2
     * Round 2: t0 vs t2, t3 vs t1
     * Round 3: t0 vs t1, t2 vs t3
     * Round 4: reverse of Round 1
     * Round 5: reverse of Round 2
     * Round 6: reverse of Round 3
     *
     * Guarantees:
     * - each pair plays twice (home/away swapped)
     * - each team plays 6 matches (3 home, 3 away)
     *
     * @return array<int, array<int, array{home:int, away:int}>>
     */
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

        // Reverse legs => same pair, swapped home/away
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

    /**
     * Swap home/away for all matches in a round.
     */
    private function reverseRound(array $round): array
    {
        return array_map(function (array $m) {
            return ['home' => $m['away'], 'away' => $m['home']];
        }, $round);
    }

    /**
     * Returns next Tuesday (if today is Tuesday, returns next week's Tuesday).
     */
    private function nextTuesday(Carbon $now): Carbon
    {
        return (clone $now)->next(Carbon::TUESDAY);
    }
}
