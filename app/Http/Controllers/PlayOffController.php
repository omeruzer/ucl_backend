<?php

namespace App\Http\Controllers;

use App\Http\Requests\PlayOff\PlayOffRequest;
use App\Http\Resources\ErrorJsonResource;
use App\Http\Resources\SuccessJsonResource;
use App\Models\League;
use App\Services\PlayOffService;

class PlayOffController extends Controller
{
    public function __construct(private readonly PlayOffService $service) {}

    private function getLeagueOrError(int $leagueId)
    {
        $league = League::find($leagueId);

        if (!$league) {
            return new ErrorJsonResource('League not found', 404);
        }

        return $league;
    }

    public function createR16(PlayOffRequest $request)
    {
        $league = $this->getLeagueOrError((int)$request->league_id);
        if ($league instanceof ErrorJsonResource) return $league;

        // HATA varsa: service fail() -> HttpResponseException fırlatır ve ErrorJsonResource döner.
        $result = $this->service->createRoundOf16($league->id);

        return new SuccessJsonResource($result);
    }

    public function playR16NextLeg(PlayOffRequest $request)
    {
        $league = $this->getLeagueOrError((int)$request->league_id);
        if ($league instanceof ErrorJsonResource) return $league;

        // playNextLeg private -> public wrapper kullan
        $result = $this->service->playR16NextLeg($league->id);

        return new SuccessJsonResource($result);
    }

    public function createQF(PlayOffRequest $request)
    {
        $league = $this->getLeagueOrError((int)$request->league_id);
        if ($league instanceof ErrorJsonResource) return $league;

        $result = $this->service->createQuarterFinals($league->id);

        return new SuccessJsonResource($result);
    }

    public function playQFNextLeg(PlayOffRequest $request)
    {
        $league = $this->getLeagueOrError((int)$request->league_id);
        if ($league instanceof ErrorJsonResource) return $league;

        $result = $this->service->playQFNextLeg($league->id);

        return new SuccessJsonResource($result);
    }

    public function createSF(PlayOffRequest $request)
    {
        $league = $this->getLeagueOrError((int)$request->league_id);
        if ($league instanceof ErrorJsonResource) return $league;

        $result = $this->service->createSemiFinals($league->id);

        return new SuccessJsonResource($result);
    }

    public function playSFNextLeg(PlayOffRequest $request)
    {
        $league = $this->getLeagueOrError((int)$request->league_id);
        if ($league instanceof ErrorJsonResource) return $league;

        $result = $this->service->playSFNextLeg($league->id);

        return new SuccessJsonResource($result);
    }

    public function createFinal(PlayOffRequest $request)
    {
        $league = $this->getLeagueOrError((int)$request->league_id);
        if ($league instanceof ErrorJsonResource) return $league;

        $result = $this->service->createFinal($league->id);

        return new SuccessJsonResource($result);
    }

    public function playFinal(PlayOffRequest $request)
    {
        $league = $this->getLeagueOrError((int)$request->league_id);
        if ($league instanceof ErrorJsonResource) return $league;

        $result = $this->service->playFinal($league->id);

        return new SuccessJsonResource($result);
    }

    public function getR16Matches($league_id)
    {
        return new SuccessJsonResource(
            $this->service->getStageMatches((int)$league_id, 'round_of_16')
        );
    }

    public function getQFMatches($league_id)
    {
        return new SuccessJsonResource(
            $this->service->getStageMatches((int)$league_id, 'quarter_final')
        );
    }

    public function getSFMatches($league_id)
    {
        return new SuccessJsonResource(
            $this->service->getStageMatches((int)$league_id, 'semi_final')
        );
    }

    public function getFinalMatch($league_id)
    {
        return new SuccessJsonResource(
            $this->service->getStageMatches((int)$league_id, 'final')
        );
    }

    public function getChampion($league_id)
    {

        $league = League::find($league_id);
        if (!$league) {
            return new ErrorJsonResource('League not found', 404);
        }

        $result = $this->service->getChampion($league->id);

        return new SuccessJsonResource($result);
    }

    
}
