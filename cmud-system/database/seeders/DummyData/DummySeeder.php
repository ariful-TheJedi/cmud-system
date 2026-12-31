<?php

namespace Database\Seeders\DummyData;

use Illuminate\Database\Seeder;
use LogicException;

class DummySeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new LogicException('Dummy data may only be seeded in local or testing environments.');
        }

        $this->call([
            InstituteDemoSeeder::class,
            AcademyDemoSeeder::class,
            FinanceDemoSeeder::class,
            StockDemoSeeder::class,
        ]);
    }
}
