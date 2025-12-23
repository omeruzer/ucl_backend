<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Fixture extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'fixtures';
    protected $fillable = [
        'league_id',
        'group_id',
        'stage',
        'week',
        'match_date',
        'home_team_id',
        'away_team_id',
        'leg_id',
        'leg',
    ];

    protected $casts = [
        'match_date' => 'datetime',
    ];

    public function league()
    {
        return $this->hasOne(League::class, 'id', 'league_id');
    }

    public function group()
    {
        return $this->hasOne(Group::class, 'id', 'group_id');
    }

    public function homeTeam()
    {
        return $this->hasOne(Team::class, 'id', 'home_team_id');
    }

    public function awayTeam()
    {
        return $this->hasOne(Team::class, 'id', 'away_team_id');
    }
    public function score()
    {
        return $this->hasOne(Score::class);
    }
}
