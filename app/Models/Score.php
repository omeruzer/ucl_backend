<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Score extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'scores';

    protected $fillable = [
        'fixture_id',
        'home_team_score',
        'away_team_score',
    ];

    public function fixture()
    {
        return $this->belongsTo(Fixture::class);
    }
}
