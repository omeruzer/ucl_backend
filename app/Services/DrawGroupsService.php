<?php

namespace App\Services;

use App\Models\League;
use App\Models\Group;
use App\Models\Team;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DrawGroupsService
{
    /**
     * Draw 32 teams into 8 groups (4 teams each) with rules:
     * - each group has 4 teams
     * - each group has 1 team from each pot (1..4)
     * - no same country in same group
     */
    public function draw(int $leagueId, int $maxAttempts = 200): array
    {
        return DB::transaction(function () use ($leagueId, $maxAttempts) {
            /** @var League $league */
            $league = League::query()->findOrFail($leagueId);

            // Ensure groups exist (8 groups)
            $groups = Group::query()
                ->where('league_id', $league->id)
                ->orderBy('id')
                ->get();

            if ($groups->count() === 0) {
                $groups = $this->createDefaultGroups($league->id); // Group 1..8
            }

            if ($groups->count() !== 8) {
                throw new RuntimeException("League must have exactly 8 groups. Found: {$groups->count()}");
            }

            // Validate team count
            $teams = Team::query()
                ->where('league_id', $league->id)
                ->select(['id', 'name', 'country_code', 'pot', 'power'])
                ->get();

            if ($teams->count() !== 32) {
                throw new RuntimeException("League must have exactly 32 teams. Found: {$teams->count()}");
            }

            // Validate pot distribution
            $pots = $teams->groupBy('pot')->map->count();
            foreach ([1,2,3,4] as $pot) {
                if (($pots[$pot] ?? 0) !== 8) {
                    $found = $pots[$pot] ?? 0;
                    throw new RuntimeException("Pot {$pot} must have 8 teams. Found: {$found}");
                }
            }

            // Clear previous draw
            DB::table('group_teams')
                ->whereIn('group_id', $groups->pluck('id'))
                ->delete();

            // In-memory state for constraints
            $groupTeamIds = [];     // groupId => [teamId...]
            $groupCountries = [];   // groupId => ['ENG' => true, ...]
            $groupPots = [];        // groupId => [1=>true,2=>true...]

            foreach ($groups as $g) {
                $groupTeamIds[$g->id] = [];
                $groupCountries[$g->id] = [];
                $groupPots[$g->id] = [];
            }

            // Try multiple attempts because constraints can dead-end
            for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
                // reset state each attempt
                foreach ($groups as $g) {
                    $groupTeamIds[$g->id] = [];
                    $groupCountries[$g->id] = [];
                    $groupPots[$g->id] = [];
                }

                // We'll build pivot inserts in memory then insert in bulk
                $pivotRows = [];

                $ok = true;

                // For each pot, assign 8 teams into 8 groups
                foreach ([1,2,3,4] as $pot) {
                    $potTeams = $teams->where('pot', $pot)->shuffle()->values();

                    // pot-level snapshot for rollback
                    $snapshot = [
                        'groupTeamIds' => $this->deepCopy($groupTeamIds),
                        'groupCountries' => $this->deepCopy($groupCountries),
                        'groupPots' => $this->deepCopy($groupPots),
                        'pivotCount' => count($pivotRows),
                    ];

                    foreach ($potTeams as $team) {
                        $eligibleGroups = $this->findEligibleGroups(
                            $groups,
                            $team,
                            $groupTeamIds,
                            $groupCountries,
                            $groupPots,
                            $pot
                        );

                        if (count($eligibleGroups) === 0) {
                            // rollback this pot and re-shuffle pot teams (break to retry attempt)
                            $groupTeamIds = $snapshot['groupTeamIds'];
                            $groupCountries = $snapshot['groupCountries'];
                            $groupPots = $snapshot['groupPots'];
                            $pivotRows = array_slice($pivotRows, 0, $snapshot['pivotCount']);

                            $ok = false;
                            break 2; // break pot loop and attempt retry
                        }

                        // pick one group randomly from eligible
                        $pickedGroup = $eligibleGroups[array_rand($eligibleGroups)];

                        // apply assignment
                        $groupId = $pickedGroup->id;

                        $groupTeamIds[$groupId][] = $team->id;
                        if (!empty($team->country_code)) {
                            $groupCountries[$groupId][$team->country_code] = true;
                        }
                        $groupPots[$groupId][$pot] = true;

                        $pivotRows[] = [
                            'group_id' => $groupId,
                            'team_id' => $team->id,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ];
                    }
                }

                if ($ok) {
                    // Persist
                    DB::table('group_teams')->insert($pivotRows);

                    // update league status (optional)
                    $league->status = 'drawn';
                    $league->save();

                    return $this->formatResult($groups, $teams);
                }
            }

            throw new RuntimeException("Draw failed after {$maxAttempts} attempts. Try adjusting constraints or team countries.");
        });
    }

    private function createDefaultGroups(int $leagueId)
    {
        $rows = [];
        for ($i = 1; $i <= 8; $i++) {
            $rows[] = [
                'league_id' => $leagueId,
                'name' => "Group {$i}",
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        DB::table('groups')->insert($rows);

        return Group::query()
            ->where('league_id', $leagueId)
            ->orderBy('id')
            ->get();
    }

    /**
     * @param \Illuminate\Support\Collection<int, Group> $groups
     * @return Group[]
     */
    private function findEligibleGroups($groups, Team $team, array $groupTeamIds, array $groupCountries, array $groupPots, int $pot): array
    {
        $eligible = [];

        foreach ($groups as $group) {
            $gid = $group->id;

            // 1) group size < 4
            if (count($groupTeamIds[$gid]) >= 4) continue;

            // 2) group has no same country
            if (!empty($team->country_code) && isset($groupCountries[$gid][$team->country_code])) continue;

            // 3) group has no team from this pot already
            if (isset($groupPots[$gid][$pot])) continue;

            $eligible[] = $group;
        }

        // Small heuristic: pick the group(s) with least remaining flexibility first
        // (optional) - for MVP, we keep it simple

        return $eligible;
    }

    private function deepCopy(array $arr): array
    {
        // sufficient for nested arrays
        return json_decode(json_encode($arr), true);
    }

    private function formatResult($groups, $teams): array
    {
        // return groups with teams assigned
        $groupTeams = DB::table('group_teams')
            ->whereIn('group_id', $groups->pluck('id'))
            ->get()
            ->groupBy('group_id');

        $teamsById = $teams->keyBy('id');

        $out = [];
        foreach ($groups as $g) {
            $rows = $groupTeams[$g->id] ?? collect();
            $outTeams = [];
            foreach ($rows as $row) {
                $t = $teamsById[$row->team_id];
                $outTeams[] = [
                    'id' => $t->id,
                    'name' => $t->name,
                    'power' => $t->power,
                    'country_code' => $t->country_code,
                    'pot' => $t->pot,
                ];
            }

            $out[] = [
                'group_id' => $g->id,
                'group_name' => $g->name,
                'teams' => $outTeams,
            ];
        }

        return $out;
    }
}
