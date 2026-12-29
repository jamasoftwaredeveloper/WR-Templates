<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Sync\ChangeLedger;
use Illuminate\Database\Seeder;
use Wr\Core\Database\Seeders\CoreSeeder;

class DatabaseSeeder extends Seeder
{
    public function run(ChangeLedger $ledger): void
    {
        $ledger->record(fn () => $this->call(CoreSeeder::class));
        $this->call(DefaultAdminSeeder::class);
    }
}
