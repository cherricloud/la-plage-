<?php

namespace Database\Seeders;

use App\Models\TaxRule;
use Illuminate\Database\Seeder;

/** GST slabs for accommodation from 22 Sep 2025. Safe to run on every deploy. Confirm with your CA. */
class TaxRuleSeeder extends Seeder
{
    public function run(): void
    {
        TaxRule::firstOrCreate(['category' => 'accommodation', 'min_amount' => 0, 'effective_from' => '2025-09-22'], ['sac_code' => '996311', 'max_amount' => 7500, 'rate' => 5]);
        TaxRule::firstOrCreate(['category' => 'accommodation', 'min_amount' => 7500.01, 'effective_from' => '2025-09-22'], ['sac_code' => '996311', 'max_amount' => null, 'rate' => 18]);
    }
}
