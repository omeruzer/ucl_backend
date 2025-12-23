<?php

namespace App\Services;

use App\Http\Resources\ErrorJsonResource;
use App\Models\Fixture;
use App\Models\Group;
use App\Models\GroupTeamPoint;
use App\Models\Score;
use App\Models\Team;
use Carbon\Carbon;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PlayOffService
{
    private const STAGE_GROUP = 'group';
    private const STAGE_R16   = 'round_of_16';
    private const STAGE_QF    = 'quarter_final';
    private const STAGE_SF    = 'semi_final';
    private const STAGE_FINAL = 'final';

    /**
     * RuntimeException yerine bunu çağır.
     * -> ErrorJsonResource formatında döner, trace basmaz.
     */
    private function fail(string $message, int $statusCode = 400): void
    {
        throw new HttpResponseException(
            (new ErrorJsonResource($message, $statusCode))->toResponse(request())
        );
    }

    // -----------------------------
    // PUBLIC: CREATE METHODS
    // -----------------------------

    public function createRoundOf16(int $leagueId, int $maxAttempts = 400): array
    {
        return DB::transaction(function () use ($leagueId, $maxAttempts) {

            if (!$this->isGroupFinished($leagueId)) {
                $this->fail('Group stage not finished yet.', 400);
            }

            if ($this->stageHasFixtures($leagueId, self::STAGE_R16)) {
                return [
                    'league_id' => $leagueId,
                    'stage' => self::STAGE_R16,
                    'message' => 'Round of 16 already exists.',
                ];
            }

            [$winners, $runners] = $this->getGroupWinnersAndRunners($leagueId);

            $pairs = null;
            for ($i = 1; $i <= $maxAttempts; $i++) {
                $try = $this->pairWinnersRunners($winners, $runners);
                if ($try) {
                    $pairs = $try;
                    break;
                }
            }

            if (!$pairs) {
                $this->fail('Could not create Round of 16 pairings (constraints too tight).', 422);
            }

            $this->insertTwoLegFixtures(
                leagueId: $leagueId,
                stage: self::STAGE_R16,
                pairs: $pairs,
                startWeek: $this->stageStartWeek(self::STAGE_R16)
            );

            return [
                'league_id' => $leagueId,
                'stage' => self::STAGE_R16,
                'created_pairs' => count($pairs),
            ];
        });
    }

    public function createQuarterFinals(int $leagueId): array
    {
        return DB::transaction(function () use ($leagueId) {

            if (!$this->isStageFinished($leagueId, self::STAGE_R16)) {
                $this->fail('R16 not finished yet.', 400);
            }

            if ($this->stageHasFixtures($leagueId, self::STAGE_QF)) {
                return [
                    'league_id' => $leagueId,
                    'stage' => self::STAGE_QF,
                    'message' => 'Quarter finals already exists.',
                ];
            }

            $winners = $this->getStageWinners($leagueId, self::STAGE_R16); // 8
            $pairs = $this->pairRandom($winners); // 4

            $this->insertTwoLegFixtures(
                leagueId: $leagueId,
                stage: self::STAGE_QF,
                pairs: $pairs,
                startWeek: $this->stageStartWeek(self::STAGE_QF)
            );

            return [
                'league_id' => $leagueId,
                'stage' => self::STAGE_QF,
                'created_pairs' => count($pairs),
            ];
        });
    }

    public function createSemiFinals(int $leagueId): array
    {
        return DB::transaction(function () use ($leagueId) {

            if (!$this->isStageFinished($leagueId, self::STAGE_QF)) {
                $this->fail('QF not finished yet.', 400);
            }

            if ($this->stageHasFixtures($leagueId, self::STAGE_SF)) {
                return [
                    'league_id' => $leagueId,
                    'stage' => self::STAGE_SF,
                    'message' => 'Semi finals already exists.',
                ];
            }

            $winners = $this->getStageWinners($leagueId, self::STAGE_QF); // 4
            $pairs = $this->pairRandom($winners); // 2

            $this->insertTwoLegFixtures(
                leagueId: $leagueId,
                stage: self::STAGE_SF,
                pairs: $pairs,
                startWeek: $this->stageStartWeek(self::STAGE_SF)
            );

            return [
                'league_id' => $leagueId,
                'stage' => self::STAGE_SF,
                'created_pairs' => count($pairs),
            ];
        });
    }

    public function createFinal(int $leagueId): array
    {
        return DB::transaction(function () use ($leagueId) {

            if (!$this->isStageFinished($leagueId, self::STAGE_SF)) {
                $this->fail('SF not finished yet.', 400);
            }

            if ($this->stageHasFixtures($leagueId, self::STAGE_FINAL)) {
                return [
                    'league_id' => $leagueId,
                    'stage' => self::STAGE_FINAL,
                    'message' => 'Final already exists.',
                ];
            }

            $winners = $this->getStageWinners($leagueId, self::STAGE_SF); // 2
            if (count($winners) !== 2) {
                $this->fail('Final requires exactly 2 teams.', 422);
            }

            $week = $this->stageStartWeek(self::STAGE_FINAL);
            $matchDate = $this->weekMatchDate($week, 0);
            $legId = (string) Str::uuid();

            Fixture::query()->create([
                'league_id' => $leagueId,
                'group_id' => null,
                'stage' => self::STAGE_FINAL,
                'week' => $week,
                'match_date' => $matchDate->toDateTimeString(),
                'home_team_id' => $winners[0],
                'away_team_id' => $winners[1],
                'leg_id' => $legId,
                'leg' => 1,
            ]);

            return [
                'league_id' => $leagueId,
                'stage' => self::STAGE_FINAL,
                'message' => 'Final created.',
            ];
        });
    }

    // -----------------------------
    // PUBLIC: PLAY METHODS (MANUAL)
    // -----------------------------

    public function playR16NextLeg(int $leagueId): array
    {
        if (!$this->stageHasFixtures($leagueId, self::STAGE_R16)) {
            $this->fail('R16 fixtures not created yet.', 400);
        }
        return $this->playNextLeg($leagueId, self::STAGE_R16);
    }

    public function playQFNextLeg(int $leagueId): array
    {
        if (!$this->stageHasFixtures($leagueId, self::STAGE_QF)) {
            $this->fail('QF fixtures not created yet.', 400);
        }
        return $this->playNextLeg($leagueId, self::STAGE_QF);
    }

    public function playSFNextLeg(int $leagueId): array
    {
        if (!$this->stageHasFixtures($leagueId, self::STAGE_SF)) {
            $this->fail('SF fixtures not created yet.', 400);
        }
        return $this->playNextLeg($leagueId, self::STAGE_SF);
    }

    public function playFinal(int $leagueId): array
    {
        return DB::transaction(function () use ($leagueId) {

            $fixture = Fixture::query()
                ->where('league_id', $leagueId)
                ->where('stage', self::STAGE_FINAL)
                ->whereDoesntHave('score')
                ->first(['id', 'home_team_id', 'away_team_id', 'match_date']);

            if (!$fixture) {
                return [
                    'league_id' => $leagueId,
                    'stage' => self::STAGE_FINAL,
                    'message' => 'Final already played (or not created).',
                ];
            }

            $home = Team::query()->findOrFail($fixture->home_team_id);
            $away = Team::query()->findOrFail($fixture->away_team_id);

            [$hs, $as] = $this->simulateScore(max(1, (int)$home->power), max(1, (int)$away->power));

            // Final berabere bitemez (skor max 6 kalsın)
            if ($hs === $as) {
                $homeWins = random_int(0, 1) === 0;

                if ($hs >= 6) {
                    if ($homeWins) {
                        $hs = 6;
                        $as = 5;
                    } else {
                        $hs = 5;
                        $as = 6;
                    }
                } else {
                    // 0-0,1-1,... gibi geldiyse kazananı +1 öne geçir
                    if ($homeWins) $hs++;
                    else $as++;
                }
            }

            Score::query()->create([
                'fixture_id' => $fixture->id,
                'home_team_score' => $hs,
                'away_team_score' => $as,
            ]);

            $winnerId = $hs > $as ? (int)$home->id : (int)$away->id;

            return [
                'league_id' => $leagueId,
                'stage' => self::STAGE_FINAL,
                'played' => 1,
                'match' => [
                    'fixture_id' => $fixture->id,
                    'home' => ['id' => $home->id, 'name' => $home->name, 'score' => $hs],
                    'away' => ['id' => $away->id, 'name' => $away->name, 'score' => $as],
                    'winner_team_id' => $winnerId,
                ],
            ];
        });
    }

    // -----------------------------
    // CORE: playNextLeg (generic)
    // -----------------------------

    private function playNextLeg(int $leagueId, string $stage): array
    {
        if (!in_array($stage, [self::STAGE_R16, self::STAGE_QF, self::STAGE_SF], true)) {
            $this->fail('Invalid stage for two-leg play.', 400);
        }

        return DB::transaction(function () use ($leagueId, $stage) {

            $nextLeg = Fixture::query()
                ->where('league_id', $leagueId)
                ->where('stage', $stage)
                ->whereDoesntHave('score')
                ->min('leg');

            if (!$nextLeg) {
                return [
                    'league_id' => $leagueId,
                    'stage' => $stage,
                    'message' => 'Stage finished.',
                ];
            }

            $fixtures = Fixture::query()
                ->where('league_id', $leagueId)
                ->where('stage', $stage)
                ->where('leg', $nextLeg)
                ->whereDoesntHave('score')
                ->orderBy('match_date')
                ->get(['id', 'leg_id', 'leg', 'week', 'match_date', 'home_team_id', 'away_team_id']);

            if ($fixtures->isEmpty()) {
                return [
                    'league_id' => $leagueId,
                    'stage' => $stage,
                    'played_leg' => (int)$nextLeg,
                    'played' => 0,
                    'matches' => [],
                ];
            }

            $teamIds = $fixtures->flatMap(fn($f) => [$f->home_team_id, $f->away_team_id])->unique()->values()->all();
            $teams = Team::query()->whereIn('id', $teamIds)->get(['id', 'name', 'power'])->keyBy('id');

            $played = [];

            foreach ($fixtures as $fixture) {
                $home = $teams[$fixture->home_team_id] ?? null;
                $away = $teams[$fixture->away_team_id] ?? null;

                if (!$home || !$away) {
                    $this->fail('Team not found for fixture ' . $fixture->id, 404);
                }

                [$hs, $as] = $this->simulateScore(max(1, (int)$home->power), max(1, (int)$away->power));

                Score::query()->create([
                    'fixture_id' => $fixture->id,
                    'home_team_score' => $hs,
                    'away_team_score' => $as,
                ]);

                $played[] = [
                    'fixture_id' => $fixture->id,
                    'leg_id' => $fixture->leg_id,
                    'leg' => (int)$fixture->leg,
                    'home' => ['id' => $home->id, 'name' => $home->name, 'score' => $hs],
                    'away' => ['id' => $away->id, 'name' => $away->name, 'score' => $as],
                ];
            }

            return [
                'league_id' => $leagueId,
                'stage' => $stage,
                'played_leg' => (int)$nextLeg,
                'played' => count($played),
                'matches' => $played,
            ];
        });
    }

    // -----------------------------
    // HELPERS
    // -----------------------------

    private function isGroupFinished(int $leagueId): bool
    {
        return !Fixture::query()
            ->where('league_id', $leagueId)
            ->where('stage', self::STAGE_GROUP)
            ->whereDoesntHave('score')
            ->exists();
    }

    private function stageHasFixtures(int $leagueId, string $stage): bool
    {
        return Fixture::query()
            ->where('league_id', $leagueId)
            ->where('stage', $stage)
            ->exists();
    }

    private function isStageFinished(int $leagueId, string $stage): bool
    {
        return !Fixture::query()
            ->where('league_id', $leagueId)
            ->where('stage', $stage)
            ->whereDoesntHave('score')
            ->exists();
    }

    private function getGroupWinnersAndRunners(int $leagueId): array
    {
        $groups = Group::query()->where('league_id', $leagueId)->orderBy('id')->get(['id', 'name']);
        if ($groups->count() !== 8) {
            $this->fail('Expected exactly 8 groups.', 422);
        }

        $winners = [];
        $runners = [];

        foreach ($groups as $g) {
            $rows = GroupTeamPoint::query()
                ->where('group_id', $g->id)
                ->orderByDesc('points')
                ->orderByDesc('avarage')
                ->limit(2)
                ->get(['team_id', 'group_id', 'points', 'avarage']);

            if ($rows->count() !== 2) {
                $this->fail("Group {$g->id} standings not complete.", 422);
            }

            $winners[] = ['team_id' => (int)$rows[0]->team_id, 'group_id' => (int)$g->id];
            $runners[] = ['team_id' => (int)$rows[1]->team_id, 'group_id' => (int)$g->id];
        }

        return [$winners, $runners];
    }

    private function pairWinnersRunners(array $winners, array $runners): ?array
    {
        shuffle($winners);
        shuffle($runners);

        $pairs = [];
        $usedRunner = [];

        foreach ($winners as $w) {
            $eligibleIdx = [];

            foreach ($runners as $idx => $r) {
                if (isset($usedRunner[$idx])) continue;
                if ((int)$r['group_id'] === (int)$w['group_id']) continue;
                $eligibleIdx[] = $idx;
            }

            if (empty($eligibleIdx)) {
                return null;
            }

            $pickIdx = $eligibleIdx[array_rand($eligibleIdx)];
            $usedRunner[$pickIdx] = true;

            $pairs[] = [(int)$w['team_id'], (int)$runners[$pickIdx]['team_id']];
        }

        return count($pairs) === 8 ? $pairs : null;
    }

    private function pairRandom(array $teamIds): array
    {
        shuffle($teamIds);
        $pairs = [];

        for ($i = 0; $i < count($teamIds); $i += 2) {
            $pairs[] = [(int)$teamIds[$i], (int)$teamIds[$i + 1]];
        }

        return $pairs;
    }

    private function insertTwoLegFixtures(int $leagueId, string $stage, array $pairs, int $startWeek): void
    {
        $now = now();

        $week1 = $startWeek;
        $week2 = $startWeek + 1;

        $leg1Tue = $this->weekMatchDate($week1, 0);
        $leg1Wed = $this->weekMatchDate($week1, 1);
        $leg2Tue = $this->weekMatchDate($week2, 0);
        $leg2Wed = $this->weekMatchDate($week2, 1);

        $rows = [];

        foreach ($pairs as $i => [$a, $b]) {
            $legId = (string) Str::uuid();

            $d1 = ($i % 2 === 0) ? $leg1Tue : $leg1Wed;
            $d2 = ($i % 2 === 0) ? $leg2Tue : $leg2Wed;

            $rows[] = [
                'league_id' => $leagueId,
                'group_id' => null,
                'stage' => $stage,
                'week' => $week1,
                'match_date' => $d1->toDateTimeString(),
                'home_team_id' => $a,
                'away_team_id' => $b,
                'leg_id' => $legId,
                'leg' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $rows[] = [
                'league_id' => $leagueId,
                'group_id' => null,
                'stage' => $stage,
                'week' => $week2,
                'match_date' => $d2->toDateTimeString(),
                'home_team_id' => $b,
                'away_team_id' => $a,
                'leg_id' => $legId,
                'leg' => 2,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('fixtures')->insert($rows);
    }

    private function getStageWinners(int $leagueId, string $stage): array
    {
        $fixtures = Fixture::query()
            ->where('league_id', $leagueId)
            ->where('stage', $stage)
            ->with('score')
            ->get();

        $byTie = $fixtures->groupBy('leg_id');

        $winners = [];

        foreach ($byTie as $legId => $tieFixtures) {
            if ($tieFixtures->count() !== 2) {
                $this->fail("Tie {$legId} does not have 2 legs.", 422);
            }

            $agg = [];

            foreach ($tieFixtures as $fx) {
                if (!$fx->score) {
                    $this->fail("Stage {$stage} not finished yet.", 400);
                }

                $agg[$fx->home_team_id] = ($agg[$fx->home_team_id] ?? 0) + (int)$fx->score->home_team_score;
                $agg[$fx->away_team_id] = ($agg[$fx->away_team_id] ?? 0) + (int)$fx->score->away_team_score;
            }

            $teamIds = array_keys($agg);
            if (count($teamIds) !== 2) {
                $this->fail('Invalid tie aggregate.', 422);
            }

            $t1 = (int)$teamIds[0];
            $t2 = (int)$teamIds[1];
            $g1 = (int)$agg[$t1];
            $g2 = (int)$agg[$t2];

            if ($g1 > $g2) $winners[] = $t1;
            elseif ($g2 > $g1) $winners[] = $t2;
            else $winners[] = random_int(0, 1) === 0 ? $t1 : $t2;
        }

        return $winners;
    }

    private function weekMatchDate(int $week, int $matchIndex): Carbon
    {
        $base = Carbon::now()->startOfDay()->next(Carbon::TUESDAY);
        $date = $base->copy()->addDays(($week - 1) * 7);

        if ($matchIndex === 1) $date->addDay();

        return $date->setTime(22, 0);
    }

    private function stageStartWeek(string $stage): int
    {
        return match ($stage) {
            self::STAGE_R16   => 7,
            self::STAGE_QF    => 9,
            self::STAGE_SF    => 11,
            self::STAGE_FINAL => 13,
            default => 1,
        };
    }

    // -----------------------------
    // SCORE SIMULATION
    // -----------------------------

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

    public function getStageMatches(int $leagueId, string $stage): array
    {
        $fixtures = Fixture::query()
            ->where('league_id', $leagueId)
            ->where('stage', $stage)
            ->with(['score', 'homeTeam:id,name', 'awayTeam:id,name'])
            ->orderBy('week')
            ->orderBy('leg')
            ->get();

        if ($fixtures->isEmpty()) {
            $this->fail('No matches found for this stage.', 404);
        }

        return [
            'league_id' => $leagueId,
            'stage' => $stage,
            'is_two_leg' => $stage !== self::STAGE_FINAL,
            'ties' => $fixtures
                ->groupBy('leg_id')
                ->map(function ($matches) {
                    return [
                        'leg_id' => $matches->first()->leg_id,
                        'matches' => $matches->map(function ($fx) {
                            return [
                                'fixture_id' => $fx->id,
                                'week' => $fx->week,
                                'leg' => (int)$fx->leg,
                                'date' => $fx->match_date,
                                'home' => [
                                    'id' => $fx->homeTeam->id,
                                    'name' => $fx->homeTeam->name,
                                    'score' => $fx->score?->home_team_score,
                                ],
                                'away' => [
                                    'id' => $fx->awayTeam->id,
                                    'name' => $fx->awayTeam->name,
                                    'score' => $fx->score?->away_team_score,
                                ],
                                'played' => (bool)$fx->score,
                            ];
                        })->values(),
                    ];
                })
                ->values(),
        ];
    }

    public function getChampion(int $leagueId): array
    {
        $final = Fixture::query()
            ->where('league_id', $leagueId)
            ->where('stage', self::STAGE_FINAL)
            ->with(['score', 'homeTeam:id,name', 'awayTeam:id,name'])
            ->first();

        if (!$final) {
            $this->fail('Final match not created yet.', 404);
        }

        if (!$final->score) {
            $this->fail('Final match not played yet.', 400);
        }

        $homeScore = (int) $final->score->home_team_score;
        $awayScore = (int) $final->score->away_team_score;

        if ($homeScore === $awayScore) {
            // normalde finalde beraberlik yok ama safety
            $this->fail('Final match ended in draw. Champion cannot be determined.', 422);
        }

        $winner =
            $homeScore > $awayScore
            ? $final->homeTeam
            : $final->awayTeam;

        $loser =
            $homeScore > $awayScore
            ? $final->awayTeam
            : $final->homeTeam;

        return [
            'league_id' => $leagueId,
            'stage' => self::STAGE_FINAL,
            'champion' => [
                'team_id' => $winner->id,
                'team_name' => $winner->name,
            ],
        ];
    }
}
