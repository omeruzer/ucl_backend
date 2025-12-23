<?php

namespace App\Http\Controllers;

use App\Http\Resources\SuccessJsonResource;
use App\Models\League;
use App\Services\PredictionService;

class PredictionController extends Controller
{
    public function __construct(private readonly PredictionService $service) {}

    public function getPredictions()
    {
        $league = League::first();

        if (!$league) {
            return new SuccessJsonResource([
                'predictions' => [],
                'message' => 'No league found',
            ]);
        }

        $predictions = $this->service->calculateChampionshipPredictions($league->id);

        return new SuccessJsonResource($predictions);
    }
}
