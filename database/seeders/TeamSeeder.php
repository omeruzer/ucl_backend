<?php

namespace Database\Seeders;

use App\Models\Team;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class TeamSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $datas = [
            // POT 1
            ['name' => 'Manchester City',    'power' => 95, 'country_code' => 'ENG', 'pot' => 1],
            ['name' => 'Real Madrid',         'power' => 94, 'country_code' => 'ESP', 'pot' => 1],
            ['name' => 'Bayern Munich',       'power' => 93, 'country_code' => 'GER', 'pot' => 1],
            ['name' => 'Paris Saint-Germain', 'power' => 92, 'country_code' => 'FRA', 'pot' => 1],
            ['name' => 'Liverpool',           'power' => 91, 'country_code' => 'ENG', 'pot' => 1],
            ['name' => 'Barcelona',           'power' => 90, 'country_code' => 'ESP', 'pot' => 1],
            ['name' => 'Inter',               'power' => 89, 'country_code' => 'ITA', 'pot' => 1],
            ['name' => 'AC Milan',            'power' => 88, 'country_code' => 'ITA', 'pot' => 1],

            // POT 2
            ['name' => 'Atletico Madrid',     'power' => 87, 'country_code' => 'ESP', 'pot' => 2],
            ['name' => 'Borussia Dortmund',   'power' => 86, 'country_code' => 'GER', 'pot' => 2],
            ['name' => 'RB Leipzig',           'power' => 85, 'country_code' => 'GER', 'pot' => 2],
            ['name' => 'Arsenal',              'power' => 84, 'country_code' => 'ENG', 'pot' => 2],
            ['name' => 'Chelsea',              'power' => 83, 'country_code' => 'ENG', 'pot' => 2],
            ['name' => 'Napoli',               'power' => 82, 'country_code' => 'ITA', 'pot' => 2],
            ['name' => 'Juventus',             'power' => 81, 'country_code' => 'ITA', 'pot' => 2],
            ['name' => 'Benfica',              'power' => 80, 'country_code' => 'POR', 'pot' => 2],

            // POT 3
            ['name' => 'Porto',                'power' => 79, 'country_code' => 'POR', 'pot' => 3],
            ['name' => 'Ajax',                 'power' => 78, 'country_code' => 'NED', 'pot' => 3],
            ['name' => 'PSV Eindhoven',         'power' => 77, 'country_code' => 'NED', 'pot' => 3],
            ['name' => 'Sporting CP',           'power' => 76, 'country_code' => 'POR', 'pot' => 3],
            ['name' => 'Sevilla',               'power' => 75, 'country_code' => 'ESP', 'pot' => 3],
            ['name' => 'Roma',                  'power' => 74, 'country_code' => 'ITA', 'pot' => 3],
            ['name' => 'Tottenham',             'power' => 73, 'country_code' => 'ENG', 'pot' => 3],
            ['name' => 'Lazio',                 'power' => 72, 'country_code' => 'ITA', 'pot' => 3],

            // POT 4
            ['name' => 'Shakhtar Donetsk',      'power' => 71, 'country_code' => 'UKR', 'pot' => 4],
            ['name' => 'Galatasaray',            'power' => 70, 'country_code' => 'TUR', 'pot' => 4],
            ['name' => 'Fenerbahce',             'power' => 69, 'country_code' => 'TUR', 'pot' => 4],
            ['name' => 'Besiktas',                 'power' => 68, 'country_code' => 'TUR', 'pot' => 4],
            ['name' => 'Celtic',                'power' => 67, 'country_code' => 'SCO', 'pot' => 4],
            ['name' => 'Red Star Belgrade',       'power' => 66, 'country_code' => 'SRB', 'pot' => 4],
            ['name' => 'Dinamo Zagreb',           'power' => 65, 'country_code' => 'CRO', 'pot' => 4],
            ['name' => 'Club Brugge',             'power' => 64, 'country_code' => 'BEL', 'pot' => 4],
        ];


        foreach ($datas as $key => $data) {
            Team::create([
                'name' => $data['name'],
                'power' => $data['power'],
                'country_code' => $data['country_code'],
                'pot' => $data['pot'],
            ]);
        }
    }
}
