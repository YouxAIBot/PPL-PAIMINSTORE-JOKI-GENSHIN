<?php

namespace Database\Seeders;

use App\Models\ExploreRegion;
use Illuminate\Database\Seeder;

/**
 * Wilayah Joki Explore Map, harga, dan daftar daerah. Aman dijalankan berulang.
 * Nama daerah bisa diubah admin di menu Wilayah Explore.
 */
class ExploreSeeder extends Seeder
{
    public function run(): void
    {
        $regions = [
            ['Mondstadt', 35000, 500, [
                'Starfell Valley', 'Galesong Hill', 'Windwail Highland', 'Brightcrown Mountains', 'Dragonspine',
            ]],
            ['Liyue', 35000, 500, [
                'Bishui Plain', 'Qiongji Estuary', 'Minlin', 'Lisha', 'Sea of Clouds',
                'The Chasm', 'The Chasm: Underground Mines', 'Chenyu Vale',
            ]],
            ['Inazuma', 40000, 1000, [
                'Narukami Island', 'Kannazuka', 'Yashiori Island', 'Watatsumi Island',
                'Seirai Island', 'Tsurumi Island', 'Enkanomiya',
            ]],
            ['Sumeru', 45000, 1500, [
                'Avidya Forest', 'Lokapala Jungle', 'Ardravi Valley', 'Ashavan Realm', 'Vissudha Field',
                'Lost Nursery', 'Desert of Hadramaveth', 'Land of Lower Setekh', 'Land of Upper Setekh',
                'Girdle of the Sands',
            ]],
            ['Fontaine', 45000, 1500, [
                'Court of Fontaine Region', 'Belleau Region', 'Beryl Region', 'Liffey Region',
                'Erinnyes Forest', 'Morte Region', 'Sea of Bygone Eras', 'Nostoi Region',
            ]],
            ['Natlan', 45000, 2000, [
                'Tequemecan Valley', 'Toyac Springs', 'Coatepec Mountain', 'Basin of Unnumbered Flames',
                'Tezcatepetonco Range', 'Ochkanatlan', 'Atocpan',
            ]],
            ['Nod-Krai', 45000, 2000, ['Nod-Krai Area 1', 'Nod-Krai Area 2', 'Nod-Krai Area 3']],
            ['Snezhnaya', 50000, 2500, ['Snezhnaya Area 1', 'Snezhnaya Area 2', 'Snezhnaya Area 3']],
        ];

        foreach ($regions as $sort => [$name, $perArea, $perPercent, $areas]) {
            $region = ExploreRegion::updateOrCreate(
                ['slug' => str($name)->slug()->toString()],
                [
                    'name' => $name,
                    'price_per_area' => $perArea,
                    'price_per_percent' => $perPercent,
                    'sort' => $sort,
                    'is_active' => true,
                ]
            );

            foreach ($areas as $areaSort => $areaName) {
                $region->areas()->updateOrCreate(
                    ['name' => $areaName],
                    ['sort' => $areaSort, 'is_active' => true]
                );
            }
        }
    }
}
