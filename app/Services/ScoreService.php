<?php

namespace App\Services;

use App\Models\Fixture;
use App\Models\Score;
use App\Models\Team;
use App\Models\GroupTeamPoint;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ScoreService
{
    public function playNextGroupWeek(int $leagueId): array
    {
        return DB::transaction(function () use ($leagueId) {

            $nextWeek = Fixture::query()
                ->where('league_id', $leagueId)
                ->where('stage', 'group')
                ->whereDoesntHave('score')
                ->min('week');

            if (!$nextWeek) {
                return [
                    'league_id' => $leagueId,
                    'stage' => 'group',
                    'played_week' => null,
                    'played' => 0,
                    'message' => 'Group stage finished.',
                    'matches' => [],
                ];
            }

            $fixtures = Fixture::query()
                ->where('league_id', $leagueId)
                ->where('stage', 'group')
                ->where('week', $nextWeek)
                ->whereDoesntHave('score')
                ->get(['id', 'group_id', 'match_date', 'home_team_id', 'away_team_id']);

            if ($fixtures->isEmpty()) {
                return [
                    'league_id' => $leagueId,
                    'stage' => 'group',
                    'played_week' => (int)$nextWeek,
                    'played' => 0,
                    'matches' => [],
                ];
            }

            $teamIds = $fixtures
                ->flatMap(fn($f) => [$f->home_team_id, $f->away_team_id])
                ->unique()
                ->values()
                ->all();

            $teams = Team::query()
                ->whereIn('id', $teamIds)
                ->get(['id', 'name', 'power'])
                ->keyBy('id');

            $playedMatches = [];

            foreach ($fixtures as $fixture) {

                $home = $teams[$fixture->home_team_id] ?? null;
                $away = $teams[$fixture->away_team_id] ?? null;

                if (!$home || !$away) {
                    throw new RuntimeException("Team not found for fixture {$fixture->id}");
                }

                $homePower = max(1, (int)$home->power);
                $awayPower = max(1, (int)$away->power);

                [$homeScore, $awayScore] = $this->simulateScore($homePower, $awayPower);

                // ✅ score kaydet
                $score = new Score();
                $score->fixture_id = $fixture->id;
                $score->home_team_score = $homeScore;
                $score->away_team_score = $awayScore;
                $score->save();

                // ✅ puanları güncelle
                $this->applyPoints(
                    groupId: (int)$fixture->group_id,
                    homeTeamId: (int)$fixture->home_team_id,
                    awayTeamId: (int)$fixture->away_team_id,
                    homeScore: (int)$homeScore,
                    awayScore: (int)$awayScore
                );

                $playedMatches[] = [
                    'fixture_id' => $fixture->id,
                    'group_id' => $fixture->group_id,
                    'match_date' => $fixture->match_date,
                    'home' => [
                        'id' => $home->id,
                        'name' => $home->name,
                        'power' => $homePower,
                        'score' => $homeScore,
                    ],
                    'away' => [
                        'id' => $away->id,
                        'name' => $away->name,
                        'power' => $awayPower,
                        'score' => $awayScore,
                    ],
                ];
            }

            return [
                'league_id' => $leagueId,
                'stage' => 'group',
                'played_week' => (int)$nextWeek,
                'played' => count($playedMatches),
                'matches' => $playedMatches,
            ];
        });
    }

    private function applyPoints(int $groupId, int $homeTeamId, int $awayTeamId, int $homeScore, int $awayScore): void
    {
        // home row
        $home = GroupTeamPoint::query()->firstOrCreate(
            ['group_id' => $groupId, 'team_id' => $homeTeamId],
            ['played' => 0, 'win' => 0, 'draw' => 0, 'loss' => 0, 'avarage' => 0, 'points' => 0]
        );

        // away row
        $away = GroupTeamPoint::query()->firstOrCreate(
            ['group_id' => $groupId, 'team_id' => $awayTeamId],
            ['played' => 0, 'win' => 0, 'draw' => 0, 'loss' => 0, 'avarage' => 0, 'points' => 0]
        );

        // played
        $home->played += 1;
        $away->played += 1;

        $home->avarage += ($homeScore - $awayScore);
        $away->avarage += ($awayScore - $homeScore);

        if ($homeScore > $awayScore) {
            $home->win += 1;
            $home->points += 3;

            $away->loss += 1;
        } elseif ($homeScore < $awayScore) {
            $away->win += 1;
            $away->points += 3;

            $home->loss += 1;
        } else {
            $home->draw += 1;
            $away->draw += 1;

            $home->points += 1;
            $away->points += 1;
        }

        $home->save();
        $away->save();
    }

    private function simulateScore(int $homePower, int $awayPower): array
    {
        $homeAdvantage = 5;

        $hp = $homePower + $homeAdvantage;
        $ap = $awayPower;

        $diff = $hp - $ap;

        $drawChance = max(12, 30 - (int)(abs($diff) / 4));
        $roll = random_int(1, 100);

        if ($roll <= $drawChance) {
            $g = $this->goalByPower(($hp + $ap) / 2);
            return [$g, $g];
        }

        $homeWinProb = max(10, min(90, 50 + (int)($diff * 0.7)));
        $homeWins = random_int(1, 100) <= $homeWinProb;

        if ($homeWins) {
            $homeGoals = $this->goalByPower($hp);
            $awayGoals = $this->goalByPower($ap * 0.6);
        } else {
            $homeGoals = $this->goalByPower($hp * 0.6);
            $awayGoals = $this->goalByPower($ap);
        }

        if ($homeGoals === $awayGoals) {
            $homeWins ? $homeGoals++ : $awayGoals++;
        }

        return [min($homeGoals, 6), min($awayGoals, 6)];
    }

    private function goalByPower(float $power): int
    {
        $base = $power / 40;
        $rand = random_int(0, 100) / 100;

        if ($rand < 0.15) return 0;
        if ($rand < 0.45) return max(1, (int)round($base));
        if ($rand < 0.75) return (int)round($base) + 1;
        return (int)round($base) + 2;
    }
}
