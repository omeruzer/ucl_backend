<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Fixture extends Model
{
    use HasFactory,SoftDeletes;

    protected $table = 'fixtures';
    protected $fillable = [
        'league_id',
        'group_id',
        'stage',
        'week',
        'match_date',
        'home_team_id',
        'away_team_id',
    ];

    protected $casts = [
        'match_date' => 'datetime',
    ];

    public function league()
    {
        return $this->belongsTo(League::class);
    }

    public function group()
    {
        return $this->belongsTo(Group::class);
    }

    public function homeTeam()
    {
        return $this->belongsTo(Team::class, 'home_team_id');
    }

    public function awayTeam()
    {
        return $this->belongsTo(Team::class, 'away_team_id');
    }

}
