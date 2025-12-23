<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class GroupTeamPoint extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'group_team_points';

    protected $fillable = [
        'group_id',
        'team_id',
        'played',
        'win',
        'draw',
        'loss',
        'avarage',
        'points',
    ];

    public function group()
    {
        return $this->belongsTo(Group::class);
    }

    public function team()
    {
        return $this->belongsTo(Team::class);
    }
}
