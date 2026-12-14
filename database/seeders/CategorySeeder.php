<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['name' => 'Receh', 'slug' => 'receh', 'sort_order' => 1],
            ['name' => 'Cinta', 'slug' => 'cinta', 'sort_order' => 2],
            ['name' => 'Kantor', 'slug' => 'kantor', 'sort_order' => 3],
            ['name' => 'Teman', 'slug' => 'teman', 'sort_order' => 4],
            ['name' => 'Keluarga', 'slug' => 'keluarga', 'sort_order' => 5],
        ];

        foreach ($categories as $category) {
            Category::query()->updateOrCreate(
                ['slug' => $category['slug']],
                [
                    'name' => $category['name'],
                    'sort_order' => $category['sort_order'],
                ],
            );
        }
    }
}
