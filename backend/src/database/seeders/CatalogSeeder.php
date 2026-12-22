<?php

namespace Database\Seeders;

use App\Models\JokiCategory;
use App\Models\JokiPackage;
use Illuminate\Database\Seeder;

/**
 * Katalog awal. Joki Explore Map tidak memakai paket lagi (lihat ExploreSeeder),
 * paket lamanya dinonaktifkan. Aman dijalankan berulang.
 */
class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        $catalog = [
            [
                'name' => 'Joki Explore Map',
                'slug' => 'joki-explore-map',
                'description' => 'Per daerah atau per persen, Mondstadt hingga Snezhnaya',
                'packages' => [],
            ],
            [
                'name' => 'Joki Satuan',
                'slug' => 'joki-satuan',
                'description' => 'Joki konten satuan seperti Spiral Abyss.',
                'packages' => [
                    ['Spiral Abyss Floor 9-12', 45000, 12],
                ],
            ],
            [
                'name' => 'Joki Quest',
                'slug' => 'joki-quest',
                'description' => 'Penyelesaian quest cerita dan Archon.',
                'packages' => [
                    ['Quest Archon Fontaine', 60000, 24],
                ],
            ],
        ];

        $explore = JokiCategory::query()->where('slug', 'joki-explore-map')->first();
        if ($explore) {
            JokiPackage::query()->where('category_id', $explore->id)->update(['is_active' => false]);
        }

        foreach ($catalog as $item) {
            $category = JokiCategory::updateOrCreate(
                ['slug' => $item['slug']],
                [
                    'name' => $item['name'],
                    'description' => $item['description'],
                    'is_active' => true,
                ]
            );

            foreach ($item['packages'] as [$name, $price, $hours]) {
                JokiPackage::updateOrCreate(
                    ['category_id' => $category->id, 'name' => $name],
                    [
                        'price' => $price,
                        'estimated_hours' => $hours,
                        'is_active' => true,
                    ]
                );
            }
        }
    }
}
