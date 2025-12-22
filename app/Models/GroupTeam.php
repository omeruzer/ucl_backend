<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class GroupTeam extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'group_teams';

    protected $fillable = [
        'group_id',
        'team_id'
    ];

    public function group()
    {
        return $this->hasOne(Group::class, 'id', 'group_id');
    }
    public function team()
    {
        return $this->hasOne(Team::class, 'id', 'team_id');
    }
}
