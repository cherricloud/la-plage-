<?php

namespace Tests\Feature;

use App\Models\Property;
use App\Models\RatePlan;
use App\Models\RoomType;
use App\Models\TaxRule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class PmsTestCase extends TestCase
{
    use RefreshDatabase;

    protected Property $property;
    protected RoomType $type;
    protected RatePlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        TaxRule::create(['min_amount' => 0, 'max_amount' => 7500, 'rate' => 5, 'effective_from' => '2025-09-22']);
        TaxRule::create(['min_amount' => 7500.01, 'max_amount' => null, 'rate' => 18, 'effective_from' => '2025-09-22']);

        $this->property = Property::create(['name' => 'La Plage Azure', 'slug' => 'azure', 'gstin' => '34ABCDE1234F1Z5']);
        $this->type = $this->property->roomTypes()->create(['name' => 'Azure Suite', 'slug' => 'azure-suite', 'base_price' => 7000, 'max_adults' => 4, 'max_occupancy' => 4, 'extra_adult_price' => 1000]);
        $this->type->rooms()->create(['property_id' => $this->property->id, 'number' => 'AZ-1']);
        $this->plan = $this->type->ratePlans()->create(['property_id' => $this->property->id, 'name' => 'Room only', 'code' => 'EP']);
    }

    protected function staff(string $role, ?Property $property = null): User
    {
        $u = User::create(['name' => $role, 'email' => $role.'-'.uniqid().'@example.test', 'password' => 'secret-pass']);
        $u->properties()->attach(($property ?? $this->property)->id, ['role' => $role]);

        return $u;
    }

    protected function owner(): User
    {
        return User::create(['name' => 'Owner', 'email' => 'owner-'.uniqid().'@example.test', 'password' => 'secret-pass', 'is_owner' => true]);
    }

    protected function bookingPayload(array $over = []): array
    {
        return array_replace_recursive([
            'room_type_id' => $this->type->id,
            'rate_plan_id' => $this->plan->id,
            'arrival' => now()->addDays(10)->toDateString(),
            'departure' => now()->addDays(12)->toDateString(),
            'adults' => 2,
            'source' => 'front_desk',
            'guest' => ['first_name' => 'Asha', 'last_name' => 'Rao', 'phone' => '9800000001', 'email' => 'asha@example.test'],
        ], $over);
    }
}
