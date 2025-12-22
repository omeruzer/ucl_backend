<?php

namespace Database\Seeders;

use App\Models\League;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class LeagueSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $datas = [
            [
                'name' => 'UEFA Champions League'
            ]
        ];

        foreach ($datas as $key => $data) {
            League::create([
                'name' => $data['name']
            ]);
        }
    }
}
