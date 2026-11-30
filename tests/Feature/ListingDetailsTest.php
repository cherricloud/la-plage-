<?php

namespace Tests\Feature;

use App\Services\Legacy\LegacyImporter;

class ListingDetailsTest extends PmsTestCase
{
    public function test_details_import_keeps_prices_and_pages_show_photos(): void
    {
        $this->type->update(['legacy_id' => 'old-1']);
        $imp = app(LegacyImporter::class);
        $imp->importDetails([[
            'id' => 'old-1', 'room_title' => 'ignored', 'weekday_price' => 1,
            'gallery_images' => json_encode(['https://laplage.in/backend/uploads/a.webp', 'http://insecure/b.jpg', '']),
            'room_amenities' => ['Private Jacuzzi', 'Wifi'], 'bed_type' => '2 Bedrooms', 'room_size' => '450 sq ft', 'room_subtitle' => 'Jacuzzi wellness',
            'room_description' => "Line one\nLine two",
        ]]);

        $t = $this->type->fresh();
        $this->assertSame(['https://laplage.in/backend/uploads/a.webp'], $t->photos);
        $this->assertSame(7000.0, (float) $t->base_price); // prices untouched

        $q = '?arrival='.now()->addDays(3)->toDateString().'&departure='.now()->addDays(5)->toDateString().'&adults=2';
        $this->get('/book'.$q)->assertOk()->assertSee('https://laplage.in/backend/uploads/a.webp', false)->assertSee('2 Bedrooms');
        $this->get('/stays/azure-suite'.$q)->assertOk()->assertSee('Private Jacuzzi')->assertSee('Jacuzzi wellness')->assertSee('og:image', false);
    }
}
