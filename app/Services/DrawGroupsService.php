<?php

namespace App\Services;

use App\Models\League;
use App\Models\Group;
use App\Models\Team;
use App\Models\GroupTeam;
use App\Models\GroupTeamPoint;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DrawGroupsService
{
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
            foreach ([1, 2, 3, 4] as $pot) {
                $cnt = Team::query()->where('pot', $pot)->count();
                if ($cnt !== 8) {
                    throw new RuntimeException("Pot {$pot} must have exactly 8 teams. Found: {$cnt}");
                }
            }

            // 3) TRY attempts (ONLY IN MEMORY)
            $finalAssignments = null; // [ ['group_id'=>, 'team_id'=>], ... ]
            for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {

                // In-memory constraints for this attempt
                $groupCountries = [];
                $groupPots = [];
                $groupCounts = [];
                foreach ($groupIds as $gid) {
                    $groupCountries[$gid] = [];
                    $groupPots[$gid] = [];
                    $groupCounts[$gid] = 0;
                }

                $assignments = [];
                $success = true;

                foreach ([1, 2, 3, 4] as $pot) {
                    $potTeams = Team::query()
                        ->where('pot', $pot)
                        ->select(['id', 'country_code', 'pot'])
                        ->inRandomOrder()
                        ->get();

                    $countryCount = $potTeams->groupBy('country_code')->map->count();
                    $potTeams = $potTeams->sortByDesc(function ($t) use ($countryCount) {
                        $cc = $t->country_code ?? '';
                        return $countryCount[$cc] ?? 0;
                    })->values();

                    foreach ($potTeams as $team) {
                        $eligible = [];

                        foreach ($groups as $group) {
                            $gid = $group->id;

                            if ($groupCounts[$gid] >= 4) continue;
                            if (isset($groupPots[$gid][$pot])) continue;
                            if (!empty($team->country_code) && isset($groupCountries[$gid][$team->country_code])) continue;

                            $eligible[] = $group;
                        }

                        if (count($eligible) === 0) {
                            $success = false;
                            break 2;
                        }

                        usort($eligible, function ($a, $b) use ($pot, $groupPots, $groupCountries) {
                            $sa = $this->groupFlexibilityScore($a->id, $pot, $groupPots, $groupCountries);
                            $sb = $this->groupFlexibilityScore($b->id, $pot, $groupPots, $groupCountries);
                            return $sa <=> $sb;
                        });

                        $pickPool = array_slice($eligible, 0, min(3, count($eligible)));
                        $pickedGroup = $pickPool[array_rand($pickPool)];
                        $gid = $pickedGroup->id;

                        // ✅ only store in memory
                        $assignments[] = [
                            'group_id' => $gid,
                            'team_id'  => $team->id,
                        ];

                        $groupCounts[$gid]++;
                        $groupPots[$gid][$pot] = true;
                        if (!empty($team->country_code)) {
                            $groupCountries[$gid][$team->country_code] = true;
                        }
                    }
                }

                // success -> keep and break
                if ($success) {
                    $finalAssignments = $assignments;
                    break;
                }
            }

            if (!$finalAssignments) {
                // ❗ DB'ye hiç dokunulmadı
                throw new RuntimeException("Draw failed after {$maxAttempts} attempts. Country distribution may make it impossible.");
            }

            // ✅ 4) NOW AND ONLY NOW: write to DB once
            // Eski kayıtları soft-delete izi bırakmadan temizle (senin istediğin)
            GroupTeam::query()->whereIn('group_id', $groupIds)->forceDelete();
            GroupTeamPoint::query()->whereIn('group_id', $groupIds)->forceDelete();

            // bulk insert group_teams
            $now = now();
            $gtRows = [];
            $gtpRows = [];

            foreach ($finalAssignments as $a) {
                $gtRows[] = [
                    'group_id' => $a['group_id'],
                    'team_id'  => $a['team_id'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                $gtpRows[] = [
                    'group_id' => $a['group_id'],
                    'team_id'  => $a['team_id'],
                    'played'   => 0,
                    'win'      => 0,
                    'draw'     => 0,
                    'loss'     => 0,
                    'avarage'  => 0,
                    'points'   => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            DB::table('group_teams')->insert($gtRows);
            DB::table('group_team_points')->insert($gtpRows);

            return $this->result($groupIds);
        });
    }

    private function groupFlexibilityScore(int $groupId, int $pot, array $groupPots, array $groupCountries): int
    {
        $score = 0;
        $score += count($groupCountries[$groupId] ?? []) * 10;
        if (isset($groupPots[$groupId][$pot])) $score += 1000;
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
