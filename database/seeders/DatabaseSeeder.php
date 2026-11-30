<?php

namespace Database\Seeders;

use App\Models\Property;
use App\Models\TaxRule;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // GST on accommodation from 22 Sep 2025: up to ₹7,500 per unit per night 5%, above that 18%.
        // Confirm with your CA before going live.
        TaxRule::insert([
            ['category' => 'accommodation', 'sac_code' => '996311', 'min_amount' => 0, 'max_amount' => 7500, 'rate' => 5, 'effective_from' => '2025-09-22', 'effective_to' => null, 'created_at' => now(), 'updated_at' => now()],
            ['category' => 'accommodation', 'sac_code' => '996311', 'min_amount' => 7500.01, 'max_amount' => null, 'rate' => 18, 'effective_from' => '2025-09-22', 'effective_to' => null, 'created_at' => now(), 'updated_at' => now()],
        ]);

        if (! app()->environment('local', 'testing')) {
            return;
        }

        // Sample data for a local test copy only. The real listings come from the current laplage.in database.
        User::create(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'change-me-now', 'is_owner' => true]);

        $listings = [
            ['Azure Suite', 9500, 4], ['The Beach', 8500, 4], ['La Plage 2', 12000, 8], ['Grand 4BHK', 18000, 14], ['Bloom', 6500, 4],
        ];
        foreach ($listings as [$name, $price, $sleeps]) {
            $p = Property::create(['name' => "La Plage {$name}", 'slug' => Str::slug($name)]);
            $t = $p->roomTypes()->create(['name' => $name, 'slug' => Str::slug($name), 'base_price' => $price, 'max_adults' => $sleeps, 'max_occupancy' => $sleeps, 'base_occupancy' => min(2, $sleeps)]);
            $t->rooms()->create(['property_id' => $p->id, 'number' => strtoupper(substr(Str::slug($name), 0, 3)).'-1']);
            $ep = $t->ratePlans()->create(['property_id' => $p->id, 'name' => 'Room only', 'code' => 'EP']);
            $t->ratePlans()->create(['property_id' => $p->id, 'name' => 'Non-refundable', 'code' => 'NRF', 'is_refundable' => false, 'free_cancel_days' => 0, 'parent_rate_plan_id' => $ep->id, 'derive_type' => 'percent', 'derive_value' => -10]);
        }
    }
}
