<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Support\Templates;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;
use Wr\Core\Database\Seeders\CoreSeeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CoreSeeder::class);
        $this->call(DefaultAdminSeeder::class);

        if (Schema::hasTable('templates')) {
            foreach (Templates::sheets() as $sheet) {
                if (! \App\Models\Template::query()->where('sheet', $sheet)->where('year', 2026)->exists()) {
                    Templates::create($sheet, 2026);
                }
            }
        }
    }
}
