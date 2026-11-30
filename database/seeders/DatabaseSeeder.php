<?php

namespace Database\Seeders;

use App\Models\Property;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(TaxRuleSeeder::class);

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
