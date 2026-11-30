<?php

namespace Tests\Feature;

use App\Models\ChannelConnection;
use App\Models\ChannelMapping;
use App\Models\ChannelOutbox;
use Illuminate\Support\Facades\Http;

class ChannelPanelTest extends PmsTestCase
{
    private function fakeChannex(): void
    {
        Http::fake([
            '*/api/v1/properties*' => Http::response(['data' => [['id' => 'cx-prop', 'attributes' => ['title' => 'Azure in Channex']]]]),
            '*/api/v1/room_types*' => Http::response(['data' => [['id' => 'cx-room', 'attributes' => ['title' => 'Suite']]]]),
            '*/api/v1/rate_plans*' => Http::response(['data' => [['id' => 'cx-rate', 'attributes' => ['title' => 'BAR']]]]),
            '*' => Http::response(['data' => []]),
        ]);
    }

    public function test_manager_connects_maps_and_full_sync_is_queued(): void
    {
        $this->fakeChannex();
        $this->actingAs($this->staff('manager'));
        $base = "/staff/p/{$this->property->id}/channels";

        $this->get($base)->assertOk()->assertSee('Not connected');
        $this->post("$base/connect", ['status' => 'draft'])->assertSessionHasErrors('api_key');
        $this->post("$base/connect", ['api_key' => 'secret-key', 'status' => 'draft'])->assertSessionHas('ok');

        $c = ChannelConnection::firstOrFail();
        $this->assertSame('secret-key', $c->credentials['api_key']);
        $this->assertStringNotContainsString('secret-key', $c->getRawOriginal('credentials')); // stored encrypted
        $this->get($base)->assertSee('Azure in Channex')->assertDontSee('secret-key');

        $this->post("$base/connect", ['external_property_id' => 'cx-prop', 'status' => 'draft']);
        $this->get($base)->assertSee('Suite')->assertSee('BAR');
        $this->post("$base/mappings", ['room_type' => [$this->type->id => 'cx-room'], 'rate_plan' => [$this->plan->id => 'cx-rate']])->assertSessionHas('ok');
        $this->assertSame(2, ChannelMapping::count());
        $this->assertSame(0, ChannelOutbox::count()); // draft: nothing goes out

        $this->post("$base/connect", ['external_property_id' => 'cx-prop', 'status' => 'testing'])->assertSessionHas('ok');
        $this->assertSame(1, ChannelOutbox::where('kind', 'full_sync')->count());

        // A rate change now queues an update for Channex
        $day = now()->addDays(3)->toDateString();
        $this->post("/staff/p/{$this->property->id}/calendar", ['from' => $day, 'to' => $day, 'rate_plan_id' => $this->plan->id, 'price' => 8000]);
        $this->assertSame(1, ChannelOutbox::where('kind', 'rates')->count());
    }

    public function test_front_desk_cannot_open_channels_and_bad_key_shows_message(): void
    {
        $this->actingAs($this->staff('front_desk'))->get("/staff/p/{$this->property->id}/channels")->assertForbidden();

        Http::fake(['*' => Http::response(['errors' => ['title' => 'Unauthorized']], 401)]);
        $this->actingAs($this->owner());
        $this->post("/staff/p/{$this->property->id}/channels/connect", ['api_key' => 'wrong', 'status' => 'draft']);
        $this->get("/staff/p/{$this->property->id}/channels")->assertOk()->assertSee("Channex didn't accept the connection", false);
    }

    public function test_mapping_ignores_other_properties_rooms(): void
    {
        $this->fakeChannex();
        $this->actingAs($this->owner());
        $other = \App\Models\Property::create(['name' => 'Bloom', 'slug' => 'bloom']);
        $otherType = $other->roomTypes()->create(['name' => 'Bloom', 'slug' => 'bloom']);
        $this->post("/staff/p/{$this->property->id}/channels/connect", ['api_key' => 'k', 'status' => 'draft']);
        $this->post("/staff/p/{$this->property->id}/channels/mappings", ['room_type' => [$otherType->id => 'x']]);
        $this->assertSame(0, ChannelMapping::count());
    }
}
