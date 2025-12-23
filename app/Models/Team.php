<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Team extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'teams';
    protected $fillable = [
        'name',
        'power',
        'country_code',
        'pot'
    ];

    public function groupTeamPoints()
    {
        return $this->hasMany(GroupTeamPoint::class);
    }
}
