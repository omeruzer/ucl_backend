<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Group extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'groups';
    protected $fillable = [
        'league_id',
        'name'
    ];

    public function league()
    {
        return $this->hasOne(League::class, 'id', 'league_id');
    }
    public function teams()
    {
        return $this->hasMany(Team::class);
    }
}
