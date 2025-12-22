<?php

namespace App\Services;

use App\Models\League;
use App\Models\Group;
use App\Models\Team;
use App\Models\GroupTeam;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DrawGroupsService
{
    /**
     * Reliable group draw with retry & heuristics.
     * Rules:
     * - 8 groups, each has 4 teams
     * - Each group gets exactly 1 team from each pot (1..4)
     * - No same country in same group
     */
    public function draw(int $leagueId, int $maxAttempts = 500): array
    {
        return DB::transaction(function () use ($leagueId, $maxAttempts) {
            $league = League::query()->findOrFail($leagueId);

            // 1) Ensure 8 groups exist
            $groups = Group::query()
                ->where('league_id', $league->id)
                ->orderBy('id')
                ->get();

            if ($groups->count() === 0) {
                for ($i = 1; $i <= 8; $i++) {
                    Group::query()->create([
                        'league_id' => $league->id,
                        'name' => "Group {$i}",
                    ]);
                }

                $groups = Group::query()
                    ->where('league_id', $league->id)
                    ->orderBy('id')
                    ->get();
            }

            if ($groups->count() !== 8) {
                throw new RuntimeException("League must have exactly 8 groups.");
            }

            $groupIds = $groups->pluck('id')->all();

            // 2) Validate pots
            foreach ([1,2,3,4] as $pot) {
                $cnt = Team::query()->where('pot', $pot)->count();
                if ($cnt !== 8) {
                    throw new RuntimeException("Pot {$pot} must have exactly 8 teams. Found: {$cnt}");
                }
            }

            // 3) TRY multiple attempts until success
            for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {

                // Clear previous draw (Eloquent)
                GroupTeam::query()
                    ->whereIn('group_id', $groupIds)
                    ->delete();

                // In-memory constraints for this attempt
                $groupCountries = [];
                $groupPots = [];
                foreach ($groupIds as $gid) {
                    $groupCountries[$gid] = []; // ['ENG'=>true]
                    $groupPots[$gid] = [];      // [1=>true]
                }

                $success = true;

                foreach ([1,2,3,4] as $pot) {
                    // pot teams - random order
                    $potTeams = Team::query()
                        ->where('pot', $pot)
                        ->select(['id','name','country_code','pot','power'])
                        ->inRandomOrder()
                        ->get();

                    // Heuristic: Place "harder" teams first (countries that already appear a lot)
                    $countryCount = $potTeams->groupBy('country_code')->map->count();
                    $potTeams = $potTeams->sortByDesc(function ($t) use ($countryCount) {
                        $cc = $t->country_code ?? '';
                        return $countryCount[$cc] ?? 0;
                    })->values();

                    // Each pot must place exactly 1 team into each group
                    foreach ($potTeams as $team) {
                        $eligible = [];

                        foreach ($groups as $group) {
                            $gid = $group->id;

                            // same pot already in group?
                            if (isset($groupPots[$gid][$pot])) continue;

                            // same country already in group?
                            if (!empty($team->country_code) && isset($groupCountries[$gid][$team->country_code])) continue;

                            // eligible
                            $eligible[] = $group;
                        }

                        if (count($eligible) === 0) {
                            $success = false;
                            break 2; // break out of pot loop -> retry whole attempt
                        }

                        // Heuristic: choose the group that has the least flexibility for this pot (reduce future deadlocks)
                        usort($eligible, function ($a, $b) use ($pot, $groupPots, $groupCountries, $groups) {
                            return $this->groupFlexibilityScore($a->id, $pot, $groupPots, $groupCountries, $groups)
                                <=> $this->groupFlexibilityScore($b->id, $pot, $groupPots, $groupCountries, $groups);
                        });

                        // pick among best few randomly (to keep randomness)
                        $pickPool = array_slice($eligible, 0, min(3, count($eligible)));
                        $pickedGroup = $pickPool[array_rand($pickPool)];
                        $gid = $pickedGroup->id;

                        GroupTeam::query()->create([
                            'group_id' => $gid,
                            'team_id'  => $team->id,
                        ]);

                        $groupPots[$gid][$pot] = true;
                        if (!empty($team->country_code)) {
                            $groupCountries[$gid][$team->country_code] = true;
                        }
                    }
                }

                if ($success) {
                    return $this->result($groupIds);
                }
            }

            // If we reach here, constraints likely impossible with the given country distribution
            throw new RuntimeException("Draw failed after {$maxAttempts} attempts. Country distribution may make it impossible.");
        });
    }

    /**
     * Lower score => less flexibility => should be picked earlier.
     * We estimate flexibility by counting how many distinct countries are already in group (more = less flexible),
     * plus whether pot is already used.
     */
    private function groupFlexibilityScore(int $groupId, int $pot, array $groupPots, array $groupCountries, $groups): int
    {
        $score = 0;

        // more countries in group => more restrictions => higher score (less flexible)
        $score += count($groupCountries[$groupId] ?? []) * 10;

        // pot already used shouldn't happen in eligible, but keep as safety
        if (isset($groupPots[$groupId][$pot])) {
            $score += 1000;
        }

        return $score;
    }

    private function result(array $groupIds): array
    {
        $rows = GroupTeam::query()
            ->whereIn('group_id', $groupIds)
            ->with(['team', 'group'])
            ->get()
            ->groupBy('group_id');

        $out = [];
        foreach ($groupIds as $gid) {
            $items = $rows[$gid] ?? collect();
            $groupName = optional($items->first())->group->name ?? null;

            $outTeams = $items->map(function (GroupTeam $gt) {
                return [
                    'id' => $gt->team->id,
                    'name' => $gt->team->name,
                    'power' => $gt->team->power,
                    'country_code' => $gt->team->country_code,
                    'pot' => $gt->team->pot,
                ];
            })->values()->all();

            $out[] = [
                'group_id' => $gid,
                'group_name' => $groupName,
                'teams' => $outTeams,
            ];
        }

        return $out;
    }
}
