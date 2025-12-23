<?php

namespace App\Services;

use App\Models\Group;
use App\Models\GroupTeamPoint;
use App\Models\Fixture;
use App\Models\Team;
use Illuminate\Support\Facades\DB;

class PredictionService
{
    public function calculateChampionshipPredictions(int $leagueId): array
    {
        // Get all groups
        $groups = Group::where('league_id', $leagueId)->get();

        if ($groups->isEmpty()) {
            return [
                'predictions' => [],
                'status' => 'no_groups',
                'message' => 'Gruplar henüz oluşturulmadı',
            ];
        }

        // Check how many weeks have been played
        $weeksPlayed = $this->getWeeksPlayed($leagueId, $groups->first()->id);

        if ($weeksPlayed < 3) {
            return [
                'predictions' => [],
                'status' => 'too_early',
                'message' => 'Tahminler için en az 3 hafta oynanmalı',
                'weeks_played' => $weeksPlayed,
            ];
        }

        // Get all teams with their current standings
        $teamPredictions = [];

        foreach ($groups as $group) {
            $standings = GroupTeamPoint::where('group_id', $group->id)
                ->with('team:id,name,power')
                ->orderByDesc('points')
                ->orderByDesc('avarage')
                ->get();

            foreach ($standings as $index => $standing) {
                $team = $standing->team;
                if (!$team) continue;

                // Calculate championship probability
                $probability = $this->calculateTeamProbability(
                    $standing,
                    $index,
                    $standings,
                    $weeksPlayed,
                    $leagueId,
                    $group->id
                );

                $teamPredictions[] = [
                    'team_id' => $team->id,
                    'team_name' => $team->name,
                    'group_name' => $group->name,
                    'current_position' => $index + 1,
                    'points' => $standing->points,
                    'played' => $standing->win + $standing->draw + $standing->loss,
                    'win' => $standing->win,
                    'draw' => $standing->draw,
                    'loss' => $standing->loss,
                    'avarage' => $standing->avarage,
                    'power' => $team->power,
                    'championship_probability' => round($probability, 2),
                ];
            }
        }

        // Sort by probability (highest first)
        usort($teamPredictions, function ($a, $b) {
            return $b['championship_probability'] <=> $a['championship_probability'];
        });

        return [
            'predictions' => $teamPredictions,
            'status' => 'active',
            'weeks_played' => $weeksPlayed,
            'weeks_remaining' => 6 - $weeksPlayed,
            'message' => 'Tahminler hesaplandı',
        ];
    }

    private function getWeeksPlayed(int $leagueId, int $groupId): int
    {
        $played = 0;

        for ($week = 1; $week <= 6; $week++) {
            $matches = Fixture::where('league_id', $leagueId)
                ->where('group_id', $groupId)
                ->where('stage', 'group')
                ->where('week', $week)
                ->with('score')
                ->get();

            if ($matches->isEmpty()) break;

            $allPlayed = $matches->every(fn($m) => $m->score !== null);
            if ($allPlayed) {
                $played = $week;
            } else {
                break;
            }
        }

        return $played;
    }

    private function calculateTeamProbability(
        $standing,
        int $position,
        $allStandings,
        int $weeksPlayed,
        int $leagueId,
        int $groupId
    ): float {
        $currentPoints = $standing->points;
        $remainingWeeks = 6 - $weeksPlayed;
        $maxPossiblePoints = $currentPoints + ($remainingWeeks * 3);

        // Base probability based on current position
        $baseProbability = match ($position) {
            0 => 35.0,  // 1st place
            1 => 25.0,  // 2nd place
            2 => 15.0,  // 3rd place
            default => 5.0,
        };

        // If all matches are played (week 6 completed)
        if ($remainingWeeks === 0) {
            return $position < 2 ? 100.0 / min(2, $allStandings->count()) : 0.0;
        }

        // Get remaining fixtures for this team
        $remainingFixtures = Fixture::where('league_id', $leagueId)
            ->where('group_id', $groupId)
            ->where('stage', 'group')
            ->where('week', '>', $weeksPlayed)
            ->where(function ($query) use ($standing) {
                $query->where('home_team_id', $standing->team_id)
                    ->orWhere('away_team_id', $standing->team_id);
            })
            ->with(['homeTeam:id,power', 'awayTeam:id,power'])
            ->get();

        // Calculate expected points from remaining matches
        $expectedPoints = 0;
        foreach ($remainingFixtures as $fixture) {
            $isHome = $fixture->home_team_id == $standing->team_id;
            $teamPower = $isHome ? $fixture->homeTeam->power : $fixture->awayTeam->power;
            $opponentPower = $isHome ? $fixture->awayTeam->power : $fixture->homeTeam->power;

            // Simple expected points calculation
            if ($isHome) $teamPower += 5; // Home advantage

            $powerDiff = $teamPower - $opponentPower;

            if ($powerDiff > 10) {
                $expectedPoints += 2.5; // Likely win
            } elseif ($powerDiff > 0) {
                $expectedPoints += 2.0; // Slight advantage
            } elseif ($powerDiff > -10) {
                $expectedPoints += 1.0; // Draw likely
            } else {
                $expectedPoints += 0.5; // Likely loss
            }
        }

        $projectedPoints = $currentPoints + $expectedPoints;

        // Check point gap with competitors
        $firstPlace = $allStandings[0];
        $secondPlace = $allStandings->count() > 1 ? $allStandings[1] : null;

        // If team is in first place
        if ($position === 0) {
            $pointGap = $secondPlace ? ($currentPoints - $secondPlace->points) : 0;

            // If gap is larger than remaining games can close
            if ($pointGap > ($remainingWeeks * 3)) {
                return 100.0;
            }

            // If gap is significant
            if ($pointGap >= 6) {
                return 85.0 + min(15.0, $pointGap * 2);
            } elseif ($pointGap >= 3) {
                return 70.0 + ($pointGap * 5);
            } else {
                return 50.0 + ($pointGap * 10);
            }
        }

        // If team is in second place
        if ($position === 1) {
            $pointGap = $currentPoints - $firstPlace->points;

            // If can catch up
            if (abs($pointGap) <= ($remainingWeeks * 3)) {
                if ($pointGap === 0) {
                    return 45.0; // Equal points
                } elseif ($pointGap >= -3) {
                    return 35.0 + (($pointGap + 3) * 3);
                } else {
                    return 20.0 + max(0, ($remainingWeeks * 3 + $pointGap) * 2);
                }
            } else {
                return 10.0; // Too far behind
            }
        }

        // For 3rd and 4th place
        if ($position === 2) {
            $pointGapToSecond = $secondPlace ? ($currentPoints - $secondPlace->points) : -100;

            if ($pointGapToSecond >= 0 && $maxPossiblePoints >= $secondPlace->points) {
                return 15.0 + min(10.0, $expectedPoints);
            } else {
                return 5.0;
            }
        }

        // 4th place or worse
        return 1.0;
    }
}
